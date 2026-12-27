<?php

use App\Models\Coupon\NewCoupon;
use App\Models\Ecommerce\Order\Order;
use App\Models\Hrm\Attendance;
use App\Models\Hrm\LeaveRequest;
use App\Models\Pos\CashTransfer\CashTransfer;
use App\Models\Pos\Contact\Contact;
use App\Models\Pos\DamageProduct\DamageProduct;
use App\Models\Pos\Expense\Expense;
use App\Models\Pos\Income\Income;
use App\Models\Pos\Investment\Investment;
use App\Models\Pos\Ledger\Ledger;
use App\Models\Pos\Product\Product;
use App\Models\Pos\Product\ProductVariant;
use App\Models\Pos\Purchase\Purchase;
use App\Models\Pos\PurchaseReturn\PurchaseReturn;
use App\Models\Pos\Sale\Sale;
use App\Models\Pos\SaleReturn\SaleReturn;
use App\Models\Pos\StockTransfer\StockTransfer;
use App\Models\Pos\Telesale\Telesale;
use App\Models\Pos\Transaction\Transaction;
use App\Models\Role\Role;
use App\Models\Setting\Setting;
use App\Models\Tenant\PaymentMethod\PaymentMethod;
use App\Models\User;

return [

    /*
    |--------------------------------------------------------------------------
    | Closing balances
    |--------------------------------------------------------------------------
    |
    | When every shop's balance is posted to its group. The midnight one is the
    | final balance of the day that just ended.
    |
    */

    'timezone' => env('FEED_TIMEZONE', 'Asia/Dhaka'),

    'closing_times' => ['00:00', '08:00', '16:00'],

    /*
    |--------------------------------------------------------------------------
    | Push notifications
    |--------------------------------------------------------------------------
    |
    | Path to the Firebase service account file. Without it nothing is pushed,
    | and the app only updates while it is open.
    |
    */

    'fcm_credentials' => env('FEED_FCM_CREDENTIALS'),

    /*
    |--------------------------------------------------------------------------
    | Employee activity
    |--------------------------------------------------------------------------
    |
    | The records whose changes are written to the history group. "name" is the
    | column that identifies one record. Set "changes" to false where the values
    | themselves must stay private.
    |
    */

    'audited' => [
        Sale::class => ['label' => 'sale', 'name' => 'full_invoice_number'],
        SaleReturn::class => ['label' => 'sale return', 'name' => 'full_invoice_number'],
        Purchase::class => ['label' => 'purchase', 'name' => 'full_invoice_number'],
        PurchaseReturn::class => ['label' => 'purchase return', 'name' => 'full_invoice_number'],
        Ledger::class => ['label' => 'payment', 'name' => 'full_invoice_number'],
        Transaction::class => ['label' => 'payment', 'name' => 'full_invoice_number'],
        Investment::class => ['label' => 'deposit', 'name' => 'title'],
        Income::class => ['label' => 'withdrawal', 'name' => 'title'],
        Expense::class => ['label' => 'expense', 'name' => 'title'],
        CashTransfer::class => ['label' => 'cash transfer', 'name' => 'reference_no'],
        StockTransfer::class => ['label' => 'stock transfer', 'name' => 'reference_no'],
        DamageProduct::class => ['label' => 'damaged product', 'name' => 'id'],
        Product::class => ['label' => 'product', 'name' => 'product_name'],
        ProductVariant::class => ['label' => 'product variant', 'name' => 'sku'],
        Order::class => ['label' => 'order', 'name' => 'invoice_number'],
        Contact::class => ['label' => 'contact', 'name' => 'name'],
        Telesale::class => ['label' => 'telesale', 'name' => 'id'],
        NewCoupon::class => ['label' => 'coupon', 'name' => 'code'],
        PaymentMethod::class => ['label' => 'payment method', 'name' => 'name'],
        Attendance::class => ['label' => 'attendance', 'name' => 'id'],
        LeaveRequest::class => ['label' => 'leave request', 'name' => 'id'],
        User::class => ['label' => 'user', 'name' => 'name'],
        Role::class => ['label' => 'role', 'name' => 'name'],
        Setting::class => ['label' => 'setting', 'name' => 'name', 'changes' => false],
    ],

];
