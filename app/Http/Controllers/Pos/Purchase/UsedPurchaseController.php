<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pos\Purchase;

use App\Exceptions\GeneralException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\Purchase\UsedPurchaseRequest;
use App\Services\Pos\Purchase\PurchaseService;
use App\Services\Pos\Purchase\UsedPurchaseService;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Buys a batch of used devices as one purchase invoice and lists each on the
 * website in a single step — what used to take three screens per device:
 * generate the IMEI barcode, create the purchase, add the pre-owned product.
 */
class UsedPurchaseController extends Controller
{
    public function __construct(
        protected PurchaseService $purchaseService,
        protected UsedPurchaseService $usedPurchaseService,
    ) {}

    /**
     * @throws GeneralException|Throwable
     */
    public function store(UsedPurchaseRequest $request)
    {
        $isAppAdmin = auth()->user()->isAppAdmin();
        $data = $request->validated();
        $tenantId = $isAppAdmin ? (int) $data['tenant_id'] : tenant()?->id;

        try {
            DB::beginTransaction();

            foreach ($data['devices'] as $device) {
                $this->usedPurchaseService->registerSerial($device, $tenantId);
            }

            $purchase = $this->usedPurchaseService->purchasePayload($data, $data['devices'], $tenantId);
            // updateStock() and createInvoiceBill() read from the request.
            $request->merge(['items' => $purchase['items']]);

            $this->purchaseService
                ->tenantProductSerialLog($purchase, $isAppAdmin)
                ->create($purchase)
                ->createItem($purchase)
                ->processSaleProductTemps($purchase)
                ->createInvoiceBill($request)
                ->updateStock($request);

            foreach ($data['devices'] as $device) {
                $this->usedPurchaseService->listOnWebsite($device);
            }

            DB::commit();

            // Same as PurchaseController::store(): outside the transaction,
            // and a failure here must not undo the committed purchase.
            try {
                $this->purchaseService->recalculateProfitLossForFulfilledSales();
            } catch (Throwable $plException) {
                report($plException);
            }

            $count = count($data['devices']);

            return successResponse($count === 1
                ? 'Used product purchased and listed on the website'
                : "{$count} used products purchased and listed on the website");
        } catch (\Exception $exception) {
            DB::rollBack();
            if ($exception->getCode() === 400) {
                throw new GeneralException($exception->getMessage(), 422, $exception);
            }
            if (app()->environment('production')) {
                throw new GeneralException('Used purchase failed', 500, $exception);
            }
            throw new GeneralException($exception->getMessage(), 500, $exception);
        }
    }
}
