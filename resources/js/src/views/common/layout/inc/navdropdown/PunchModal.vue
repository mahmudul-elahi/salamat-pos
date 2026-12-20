<script setup>
import { ref, computed, onMounted } from "vue";
import { useI18n } from "vue-i18n";
import { useToast } from "vue-toastification";
import { format, parse, isToday, isValid } from "date-fns";
import { LogIn, LogOut, MapPin, WarningTriangle, Camera, EditPencil, Clock, Home } from "@iconoir/vue";
import Axios from "@/services/axios";
import { HRM_ATTENDANCES } from "@/services/endpoints/hrm.js";
import SelfieCapture from "./SelfieCapture.vue";

const props = defineProps({
    modalId: { type: String, default: 'punch-attendance-modal' },
    mode: { type: String, required: true }, // 'in' | 'out'
    todayStatus: { type: Object, default: () => ({}) },
});

const emit = defineEmits(["close", "success"]);

const { t } = useI18n();
const toast = useToast();

const now              = ref(new Date());
const note             = ref('');
const workFromHome     = ref(false);
const submitting       = ref(false);
const selectedShiftId  = ref(null);
const selfieBlob       = ref(null);

const availableWorkShifts = computed(() => props.todayStatus?.available_work_shifts ?? []);
const multipleShifts      = computed(() => !isPunchOut.value && availableWorkShifts.value.length > 1);

/* ── Location state ─────────────────────────────────── */
const ip            = ref(null);
const latitude      = ref(null);
const longitude     = ref(null);
const address       = ref(null);
const locationError = ref(null);
const locationLoading = ref(false);

const geoProvider = computed(() => props.todayStatus?.geo_provider ?? 'none');
const geoApiKey   = computed(() => props.todayStatus?.geo_api_key  ?? null);

const isPunchOut = computed(() => props.mode === 'out');

/* ── Punch-out summary: punch-in date and time worked so far ── */
const punchInStart = computed(() => {
    const { in_date: d, in_time: tm } = props.todayStatus ?? {};
    if (!d || !tm) return null;
    const start = parse(`${d} ${tm}`, 'yyyy-MM-dd h:mm a', new Date());
    return isValid(start) ? start : null;
});

const inDateLabel = computed(() => {
    const raw = props.todayStatus?.in_date;
    const d = raw ? parse(raw, 'yyyy-MM-dd', new Date()) : null;
    if (!d || !isValid(d)) return raw ?? '';
    return isToday(d) ? `${t('today')} · ${format(d, 'dd-MM-yyyy')}` : format(d, 'dd-MM-yyyy');
});

const workedLabel = computed(() => {
    if (!punchInStart.value) return null;
    const mins = Math.floor((now.value - punchInStart.value) / 60000);
    if (mins < 0 || mins > 24 * 60) return null;
    return `${Math.floor(mins / 60)}h ${mins % 60}m`;
});

/* ── Static map image URL ───────────────────────────── */
const mapImageUrl = computed(() => {
    if (!latitude.value || !longitude.value) return null;
    const lat = latitude.value;
    const lon = longitude.value;
    const key = geoApiKey.value;

    if (geoProvider.value === 'mapbox' && key) {
        return `https://api.mapbox.com/styles/v1/mapbox/streets-v11/static/pin-s+dc2626(${lon},${lat})/${lon},${lat},14,0/640x320?access_token=${key}`;
    }
    if (geoProvider.value === 'google_map' && key) {
        return `https://maps.googleapis.com/maps/api/staticmap?center=${lat},${lon}&zoom=14&size=640x320&markers=color:red%7C${lat},${lon}&key=${key}`;
    }
    // ip_geolocation with coordinates: use free OSM static map
    if (geoProvider.value === 'ip_geolocation') {
        return `https://staticmap.openstreetmap.de/staticmap.php?center=${lat},${lon}&zoom=14&size=640x320&markers=${lat},${lon},red-pushpin`;
    }
    return null;
});

/* ── IP fetch ───────────────────────────────────────── */
const fetchIp = async () => {
    try {
        const res  = await fetch('https://api.ipify.org?format=json');
        const data = await res.json();
        ip.value   = data.ip;
    } catch {
        ip.value = null;
    }
};

/* ── Reverse geocode after browser GPS ─────────────── */
const fetchAddress = async () => {
    if (!latitude.value || !longitude.value || !geoApiKey.value) return;
    const lat = latitude.value;
    const lon = longitude.value;
    const key = geoApiKey.value;

    try {
        if (geoProvider.value === 'mapbox') {
            const res  = await fetch(
                `https://api.mapbox.com/geocoding/v5/mapbox.places/${lon},${lat}.json?access_token=${key}`
            );
            const data = await res.json();
            address.value = data.features?.[0]?.place_name ?? null;
        } else if (geoProvider.value === 'google_map') {
            const res  = await fetch(
                `https://maps.googleapis.com/maps/api/geocode/json?latlng=${lat},${lon}&key=${key}`
            );
            const data = await res.json();
            address.value = data.results?.[0]?.formatted_address ?? null;
        }
    } catch {
        // address stays null — non-critical
    }
};

/* ── Browser GPS (mapbox / google_map) ─────────────── */
const fetchLocation = () => {
    if (!navigator.geolocation) {
        locationError.value = t('location_not_supported');
        return;
    }
    locationLoading.value = true;
    navigator.geolocation.getCurrentPosition(
        async (pos) => {
            latitude.value      = pos.coords.latitude;
            longitude.value     = pos.coords.longitude;
            locationError.value = null;
            locationLoading.value = false;
            await fetchAddress();
        },
        (err) => {
            locationError.value = err.code === err.PERMISSION_DENIED
                ? t('location_permission_denied')
                : t('could_not_determine_location');
            locationLoading.value = false;
        },
        { timeout: 10000 }
    );
};

/* ── IP Geolocation provider ────────────────────────── */
const fetchIpGeolocation = async () => {
    locationLoading.value = true;
    try {
        const key = geoApiKey.value;
        const url = key
            ? `https://api.ipgeolocation.io/ipgeo?apiKey=${key}`
            : `https://api.ipgeolocation.io/ipgeo`;
        const res  = await fetch(url);
        const data = await res.json();
        ip.value        = data.ip        ?? null;
        latitude.value  = data.latitude  ? parseFloat(data.latitude)  : null;
        longitude.value = data.longitude ? parseFloat(data.longitude) : null;
        address.value   = [data.district, data.city, data.state_prov, data.country_name]
            .filter(Boolean).join(', ') || null;
    } catch {
        locationError.value = 'Could not fetch IP geolocation data';
    } finally {
        locationLoading.value = false;
    }
};

/* ── Bootstrap on mount ─────────────────────────────── */
onMounted(() => {
    const provider = geoProvider.value;

    if (provider === 'ip_geolocation') {
        fetchIpGeolocation();
    } else {
        fetchIp();
        if (provider === 'mapbox' || provider === 'google_map') {
            fetchLocation();
        }
    }
});

/* ── Submit ─────────────────────────────────────────── */
const submit = () => {
    submitting.value = true;

    const formData = new FormData();
    if (note.value) formData.append('note', note.value);
    if (ip.value) formData.append('ip', ip.value);
    if (latitude.value !== null) formData.append('latitude', latitude.value);
    if (longitude.value !== null) formData.append('longitude', longitude.value);
    if (address.value) formData.append('address', address.value);
    if (locationError.value) formData.append('location_error', locationError.value);
    if (selfieBlob.value) formData.append('selfie', selfieBlob.value, 'selfie.jpg');

    if (!isPunchOut.value) {
        formData.append('work_from_home', workFromHome.value ? '1' : '0');
        if (selectedShiftId.value) {
            formData.append('work_shift_id', selectedShiftId.value);
        }
    }

    const url = isPunchOut.value
        ? `${HRM_ATTENDANCES}/punch-out`
        : `${HRM_ATTENDANCES}/punch-in`;

    Axios.post(url, formData, { headers: { 'Content-Type': 'multipart/form-data' } })
        .then(({ data }) => {
            toast.success(data.message);
            emit('success');
            emit('close');
        })
        .catch(({ response }) => {
            toast.error(response?.data?.message ?? 'Something went wrong');
        })
        .finally(() => {
            submitting.value = false;
        });
};
</script>

<template>
    <app-modal :modal-id="modalId" modal-size="large"
        :title="isPunchOut ? $t('punch_out') : $t('punch_in')"
        :save-button-label="isPunchOut ? $t('punch_out') : $t('punch_in')"
        :preloader="submitting" @submit="submit" @close="$emit('close')">
        <template #body>

            <!-- Time summary -->
            <div class="punch-summary mb-3" :class="isPunchOut ? 'punch-summary--out' : 'punch-summary--in'">
                <template v-if="isPunchOut">
                    <div class="punch-time">
                        <div class="punch-icon punch-icon--in"><LogIn /></div>
                        <div>
                            <p class="punch-time__label">{{ $t('punch_in_date_time') }}</p>
                            <p class="punch-time__value">{{ todayStatus.in_time }}</p>
                            <p class="punch-time__date">{{ inDateLabel }}</p>
                            <span v-if="todayStatus.work_from_home" class="punch-tag">
                                <Home width="12" height="12" /> {{ $t('work_from_home') }}
                            </span>
                        </div>
                    </div>

                    <div v-if="workedLabel" class="punch-duration">
                        <span class="punch-duration__pill"><Clock width="14" height="14" /> {{ workedLabel }}</span>
                        <span class="punch-duration__label">{{ $t('total_worked') }}</span>
                    </div>
                    <div v-else class="punch-duration punch-duration--empty"></div>

                    <div class="punch-time">
                        <div class="punch-icon punch-icon--out"><LogOut /></div>
                        <div>
                            <p class="punch-time__label">{{ $t('punch_out_date_time') }}</p>
                            <p class="punch-time__value">{{ format(now, 'h:mm a') }}</p>
                            <p class="punch-time__date">{{ $t('today') }} · {{ format(now, 'dd-MM-yyyy') }}</p>
                        </div>
                    </div>
                </template>

                <template v-else>
                    <div class="punch-time">
                        <div class="punch-icon punch-icon--in"><LogIn /></div>
                        <div>
                            <p class="punch-time__label">{{ $t('punch_in_date_time') }}</p>
                            <p class="punch-time__value">{{ format(now, 'h:mm a') }}</p>
                            <p class="punch-time__date">{{ $t('today') }} · {{ format(now, 'dd-MM-yyyy') }}</p>
                        </div>
                    </div>
                    <label for="punch_work_from_home" class="punch-wfh ms-auto"
                        :class="{ 'punch-wfh--on': workFromHome }">
                        <Home width="15" height="15" />
                        {{ $t('work_from_home') }}
                        <span class="form-check form-switch mb-0 ms-1">
                            <input id="punch_work_from_home" class="form-check-input" type="checkbox"
                                v-model="workFromHome" />
                        </span>
                    </label>
                </template>
            </div>

            <div v-if="multipleShifts" class="mb-3">
                <label class="form-label mb-1 fw-semibold">{{ $t('work_shift') }} <span class="text-danger">*</span></label>
                <select class="form-select" v-model="selectedShiftId" required>
                    <option :value="null" disabled>{{ $t('select_work_shift') }}</option>
                    <option v-for="shift in availableWorkShifts" :key="shift.id" :value="shift.id">
                        {{ shift.name }}
                    </option>
                </select>
            </div>

            <!-- Location card -->
            <div class="punch-card punch-location mb-3">
                <div class="punch-card__head">
                    <MapPin width="16" height="16" /> {{ $t('location') }}
                </div>

                <div v-if="locationLoading" class="punch-location__loading">
                    <div class="spinner-border spinner-border-sm text-secondary me-2"></div>
                    {{ $t('detecting_location') }}
                </div>

                <template v-else>
                    <div class="punch-location__info">
                        <div class="punch-location__row">
                            <span class="punch-location__label">{{ $t('ip_address') }}</span>
                            <span class="punch-location__value">{{ ip ?? '—' }}</span>
                        </div>
                        <div v-if="latitude && longitude" class="punch-location__row">
                            <span class="punch-location__label">{{ $t('coordinates') }}</span>
                            <span class="punch-location__value">
                                {{ latitude.toFixed(6) }}, {{ longitude.toFixed(6) }}
                            </span>
                        </div>
                        <div v-if="address" class="punch-location__row">
                            <span class="punch-location__label">{{ $t('address') }}</span>
                            <span class="punch-location__value">{{ address }}</span>
                        </div>
                        <div v-if="locationError" class="punch-location__error">
                            <WarningTriangle width="15" height="15" /> {{ locationError }}
                        </div>
                    </div>

                    <div v-if="mapImageUrl" class="punch-location__map">
                        <img :src="mapImageUrl" alt="Location map" loading="lazy" />
                    </div>
                </template>
            </div>

            <!-- Selfie + note -->
            <div class="row g-3">
                <div class="col-md-5">
                    <div class="punch-section-title">
                        <Camera width="16" height="16" /> {{ $t('selfie') }}
                        <span class="punch-optional">{{ $t('optional') }}</span>
                    </div>
                    <selfie-capture v-model="selfieBlob" />
                </div>
                <div class="col-md-7 d-flex flex-column">
                    <div class="punch-section-title">
                        <EditPencil width="16" height="16" /> {{ $t('note') }}
                        <span class="punch-optional">{{ $t('optional') }}</span>
                    </div>
                    <textarea class="form-control punch-note" rows="4" v-model="note"
                        :placeholder="isPunchOut ? $t('punch_out_note_hint') : $t('punch_in_note_hint')"></textarea>
                </div>
            </div>

        </template>
    </app-modal>
</template>

<style scoped lang="scss">
p { margin: 0; }

/* Time summary strip */
.punch-summary {
    --tone: 16, 160, 112;
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 14px 18px;
    padding: 14px 16px;
    border-radius: 6px;
    border: 1px solid rgba(var(--tone), 0.2);
    background: rgba(var(--tone), 0.06);

    /* Punch out: neutral card, in-time | worked | out-time */
    &--out {
        display: grid;
        grid-template-columns: 1fr auto 1fr;
        border-color: var(--border-color);
        background: color-mix(in srgb, var(--font-color) 3%, transparent);

        .punch-time:last-child { justify-self: end; }
    }
}

.punch-duration {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 4px;
    min-width: 150px;
    position: relative;

    /* thin line running through the pill toward both times */
    &::before {
        content: '';
        position: absolute;
        top: 14px;
        left: 0;
        right: 0;
        border-top: 1px dashed var(--border-color);
    }

    &__pill {
        position: relative;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        height: 28px;
        padding: 0 10px;
        border-radius: 6px;
        border: 1px solid var(--border-color);
        background: var(--white);
        font-size: 13px;
        font-weight: 700;
        color: var(--font-color);

        svg { color: var(--secondary-font-color, #6b7280); }
    }

    &__label {
        font-size: 11px;
        color: var(--secondary-font-color, #6b7280);
    }
}

.punch-tag {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    margin-top: 5px;
    padding: 1px 6px;
    border-radius: 4px;
    background: rgba(16, 160, 112, 0.1);
    color: #059669;
    font-size: 11px;
    font-weight: 600;
}

.punch-time {
    display: flex;
    align-items: center;
    gap: 12px;

    &__label {
        font-size: 12px;
        color: var(--secondary-font-color, #6b7280);
    }

    &__value {
        font-size: 20px;
        font-weight: 700;
        line-height: 1.25;
        color: var(--font-color);
    }

    &__date {
        font-size: 12px;
        color: var(--secondary-font-color, #6b7280);
    }
}

.punch-icon {
    width: 42px;
    height: 42px;
    border-radius: 6px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    color: #fff;

    &--in  { background: linear-gradient(135deg, #10b981, #059669); }
    &--out { background: linear-gradient(135deg, #ef4444, #dc2626); }

    svg { width: 20px; height: 20px; }
}

/* Work-from-home toggle as a small pill */
.punch-wfh {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 34px;
    padding: 0 10px;
    border-radius: 6px;
    border: 1px solid var(--border-color);
    background: var(--white);
    font-size: 13px;
    font-weight: 500;
    color: var(--font-color);
    cursor: pointer;
    user-select: none;
    transition: border-color 0.2s ease, color 0.2s ease;

    &--on {
        border-color: rgba(16, 160, 112, 0.45);
        color: #059669;
    }

    .form-switch { padding-left: 2.25em; min-height: 0; }
    .form-check-input { cursor: pointer; margin-top: 0; }
}

/* Shared card */
.punch-card {
    border: 1px solid var(--border-color);
    border-radius: 6px;
    overflow: hidden;
    background: var(--white);

    &__head {
        display: flex;
        align-items: center;
        gap: 7px;
        padding: 10px 16px;
        border-bottom: 1px solid var(--border-color);
        font-size: 13px;
        font-weight: 600;
        color: var(--font-color);

        svg { color: var(--secondary-font-color, #6b7280); }
    }
}

.punch-location {
    &__loading {
        padding: 14px 16px;
        display: flex;
        align-items: center;
        font-size: 13px;
        color: var(--secondary-font-color, #6b7280);
    }

    &__info {
        padding: 12px 16px;
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    &__row {
        display: flex;
        gap: 10px;
        font-size: 13px;
        line-height: 1.4;
    }

    &__label {
        width: 100px;
        flex-shrink: 0;
        color: var(--secondary-font-color, #6b7280);
    }

    &__value {
        color: var(--font-color);
        font-weight: 600;
        word-break: break-all;
    }

    &__error {
        display: flex;
        align-items: center;
        gap: 7px;
        padding: 7px 10px;
        border-radius: 6px;
        background: rgba(217, 119, 6, 0.08);
        color: #b45309;
        font-size: 13px;

        svg { flex-shrink: 0; }
    }

    &__map {
        border-top: 1px solid var(--border-color);
        img {
            display: block;
            width: 100%;
            height: 220px;
            object-fit: cover;
        }
    }
}

/* Selfie / note headings */
.punch-section-title {
    display: flex;
    align-items: center;
    gap: 7px;
    margin-bottom: 8px;
    font-size: 13px;
    font-weight: 600;
    color: var(--font-color);

    svg { color: var(--secondary-font-color, #6b7280); }
}

.punch-optional {
    margin-left: 2px;
    padding: 1px 7px;
    border-radius: 4px;
    background: color-mix(in srgb, var(--font-color) 7%, transparent);
    color: var(--secondary-font-color, #6b7280);
    font-size: 11px;
    font-weight: 500;
}

.punch-note {
    flex: 1;
    min-height: 120px;
    resize: vertical;
}

@media (max-width: 575px) {
    .punch-summary--out {
        grid-template-columns: 1fr;

        .punch-time:last-child { justify-self: start; }
    }
    .punch-duration {
        align-items: center;
        flex-direction: row;
        gap: 8px;
        &::before { display: none; }
    }
    .punch-duration--empty { display: none; }
    .punch-wfh { margin-left: 0 !important; }
}
</style>
