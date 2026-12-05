# MinIO on the VPS: replacing AWS S3

This guide moves file storage from AWS S3 to MinIO on our own VPS. MinIO speaks the S3 protocol, so salamat-pos and tekzo-api keep using the `s3` disk: only `.env` changes. The storefront (`tekzo_website`) needs a small code change, because it hardcodes the S3 and CloudFront hostnames.

> ⚠️ **Existing files can't be copied yet, because AWS is unavailable.** After the switch, **new uploads work**, but images and attachments uploaded before the switch will show as broken until AWS is reachable again. Then run [step 8](#8-when-aws-is-back-copy-the-old-files). Keep the **bucket name and region the same as on AWS**: the apps rewrite old AWS links to the new domain, so old files reappear on their own once they are copied.

> ⛔ **Don't clear the storefront's Next.js image cache until the end ([step 9](#9-last-step-clear-the-storefront-image-cache)).** The live site's images currently come only from that cache.

Replace these placeholders throughout:

| Placeholder | Example |
|---|---|
| `files.example.com` | The domain for MinIO, e.g. `files.tekzo.com.bd` |
| `<root-password>` | A long random password for the MinIO admin |
| `<app-secret>` | A long random password for the app user |

Generate passwords with `openssl rand -base64 32`.

## 1. Before you start

- [ ] A DNS **A record** for `files.example.com` points to the VPS IP.
- [ ] Docker is installed: `docker --version`
- [ ] There is enough disk space for uploads to grow: `df -h /srv`

## 2. Run MinIO

```bash
sudo mkdir -p /srv/minio/data

docker run -d --name minio --restart unless-stopped \
  -p 127.0.0.1:9000:9000 \
  -p 127.0.0.1:9001:9001 \
  -e MINIO_ROOT_USER=admin \
  -e MINIO_ROOT_PASSWORD='<root-password>' \
  -e MINIO_SITE_REGION=ap-south-1 \
  -v /srv/minio/data:/data \
  minio/minio server /data --console-address ":9001"
```

- Ports are bound to `127.0.0.1` only: the outside world reaches MinIO through Nginx (step 3), never directly.
- `MINIO_SITE_REGION=ap-south-1` must match `AWS_DEFAULT_REGION` in the apps.

✅ Check: `curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:9000/minio/health/live` prints `200`.

## 3. Nginx and SSL

Create `/etc/nginx/sites-available/minio`:

```nginx
server {
    listen 80;
    server_name files.example.com;

    client_max_body_size 100M;
    ignore_invalid_headers off;
    proxy_buffering off;
    proxy_request_buffering off;

    location / {
        proxy_set_header Host $http_host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_connect_timeout 300;
        proxy_http_version 1.1;
        proxy_set_header Connection "";
        chunked_transfer_encoding off;

        proxy_pass http://127.0.0.1:9000;
    }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/minio /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d files.example.com
```

`proxy_set_header Host $http_host` is required: without it, MinIO rejects signed uploads with `SignatureDoesNotMatch`.

✅ Check: `curl -I https://files.example.com/minio/health/live` returns `200`.

**Admin console:** don't expose it publicly. Open it through an SSH tunnel when needed:

```bash
ssh -L 9001:127.0.0.1:9001 user@vps    # then browse http://localhost:9001
```

## 4. Create the bucket and the app user

Install the MinIO client:

```bash
curl -o /usr/local/bin/mc https://dl.min.io/client/mc/release/linux-amd64/mc
chmod +x /usr/local/bin/mc
```

```bash
mc alias set local http://127.0.0.1:9000 admin '<root-password>'

# Same bucket name as on AWS
mc mb local/salamat-innovation

# Files are served by public URL, like before
mc anonymous set download local/salamat-innovation

# A dedicated user for the apps (never give them the root password)
mc admin user add local salamat-app '<app-secret>'
mc admin policy attach local readwrite --user salamat-app
```

✅ Check:

```bash
echo ok > /tmp/test.txt
mc cp /tmp/test.txt local/salamat-innovation/test.txt
curl https://files.example.com/salamat-innovation/test.txt   # prints: ok
mc rm local/salamat-innovation/test.txt
```

## 5. Switch salamat-pos and tekzo-api

In **both** apps' `.env`, change only these lines:

```env
AWS_ACCESS_KEY_ID=salamat-app
AWS_SECRET_ACCESS_KEY=<app-secret>
AWS_DEFAULT_REGION=ap-south-1
AWS_BUCKET=salamat-innovation
AWS_ENDPOINT=https://files.example.com
AWS_USE_PATH_STYLE_ENDPOINT=true
AWS_URL=https://files.example.com/salamat-innovation
```

In **tekzo-api** only, also add this line, because its invoice logo default points at AWS:

```env
INVOICE_CONFIRM_LOGO_URL=https://files.example.com/salamat-innovation/575/TEKZO-Logo-1000x500.png
```

Then, in each app's folder:

```bash
php artisan config:clear      # or config:cache if you cache config in production
php artisan queue:restart
```

✅ Check:

```bash
php artisan tinker --execute 'Storage::disk("s3")->put("health.txt", "ok"); echo Storage::disk("s3")->url("health.txt");'
```

This prints `https://files.example.com/salamat-innovation/health.txt`, and opening it in a browser shows `ok`. Then upload a product image or a purchase bill attachment in the POS and confirm it opens.

## 6. Storefront (`tekzo_website`) code change

The storefront hardcodes the old hosts, so MinIO images would be blocked or rewritten to CloudFront. Add `files.example.com` in these places and redeploy:

| File | Change |
|---|---|
| `next.config.mjs` → `images.remotePatterns` | Add `{ protocol: "https", hostname: "files.example.com", pathname: "/**" }` |
| `src/utils/variantImages.ts` | Add `"files.example.com"` to the allowed hosts list |
| `src/lib/search/resolveProductImage.ts` | Add `"files.example.com"` to the allowed hosts; don't rewrite it to CloudFront |

After deploying, re-sync the search index from salamat-pos so stored image URLs are refreshed:

```bash
php artisan products:sync-search-index --all
```

## 7. Backups (required: AWS used to do this for us)

On a single VPS, a lost disk means lost files. Set up at least a nightly copy to a **different** machine:

```bash
# On the VPS, once: register the backup target (another server running MinIO, or any S3-compatible storage)
mc alias set backup https://backup-host <key> <secret>

# crontab -e
0 2 * * * /usr/local/bin/mc mirror --overwrite local/salamat-innovation backup/salamat-innovation >> /var/log/minio-backup.log 2>&1
```

Also keep an eye on disk usage: `mc du local/salamat-innovation` and `df -h /srv`.

## 8. When AWS is back: copy the old files

Run this from the VPS. It only copies files that MinIO doesn't have yet, so it is safe to re-run if it stops halfway:

```bash
mc alias set aws https://s3.ap-south-1.amazonaws.com <AWS_KEY> <AWS_SECRET>
mc du aws/salamat-innovation          # check the size fits on the VPS first
mc mirror --preserve aws/salamat-innovation local/salamat-innovation
```

No database changes are needed: old `...s3.ap-south-1.amazonaws.com/...` links are rewritten to `files.example.com` by the apps, as long as the bucket name and region are unchanged.

## 9. Last step: clear the storefront image cache

> ⛔ **Do not clear the storefront cache before this step.** While AWS is down, the images the live site shows come only from the Next.js image cache on the website server (`.next/cache/images`, or `.next/standalone/.next/cache/images` in the standalone build). It is the only copy of those images. Back it up now: `tar czf ~/next-image-cache-$(date +%F).tar.gz <app>/.next/cache/images`, and copy the file off the server. Don't redeploy the website from a clean folder until it is backed up.

Clear it **only when all of these are done**:

- [ ] MinIO is live, and salamat-pos and tekzo-api upload to it (step 5).
- [ ] The storefront change is deployed (step 6).
- [ ] The old images are restored into MinIO (step 8, or re-uploaded).
- [ ] A few product pages are checked, and their image URLs point to `files.example.com`.

Then, on the website server:

```bash
rm -rf <app>/.next/cache/images      # the backup tarball from above stays
pm2 restart <website-process>
```

The site re-fetches each image from MinIO the first time it's requested. Finally, remove the "DO NOT CLEAR THE IMAGE CACHE" notice from the top of the `tekzo_website` README.

## Rolling back to AWS

Restore the previous `AWS_*` values in `.env`, run `php artisan config:clear && php artisan queue:restart`, and copy files uploaded during the MinIO period back with `mc mirror local/salamat-innovation aws/salamat-innovation`.

## Troubleshooting

| Symptom | Fix |
|---|---|
| `SignatureDoesNotMatch` on upload | Nginx is missing `proxy_set_header Host $http_host`, or `AWS_ENDPOINT` doesn't match the domain exactly. |
| `AuthorizationHeaderMalformed` / region error | `AWS_DEFAULT_REGION` and `MINIO_SITE_REGION` differ. Make both `ap-south-1`. |
| Upload works, but the image URL shows `AccessDenied` | Run `mc anonymous set download local/salamat-innovation`. |
| `413 Request Entity Too Large` | Raise `client_max_body_size` in the Nginx config. |
| URLs still point to AWS | Config is cached: `php artisan config:clear`, then restart PHP-FPM and the queue workers. |
| Images upload fine but don't show on the storefront | Step 6 isn't deployed yet. |
| Old images are broken | Expected until AWS is back and step 8 has run. |
