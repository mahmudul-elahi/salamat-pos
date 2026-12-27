<?php

use App\Models\Attribute\Attribute;
use App\Models\Attribute\AttributeValue;
use App\Models\Coupon\CustomerLevel;
use App\Models\Coupon\NewCoupon;
use App\Models\Customization\Customization;
use App\Models\Ecommerce\Career\Career;
use App\Models\Ecommerce\Career\CareerApplie;
use App\Models\Ecommerce\ContactMessage\ContactMessage;
use App\Models\Ecommerce\Elite\Elite;
use App\Models\Ecommerce\Emi\EmiBank;
use App\Models\Ecommerce\Emi\EmiTenure;
use App\Models\Ecommerce\Faq\Faq;
use App\Models\Ecommerce\Faq\FaqCategory;
use App\Models\Ecommerce\MediaFolder\MediaFolder;
use App\Models\Ecommerce\Offer\Offer;
use App\Models\Ecommerce\Order\Order;
use App\Models\Ecommerce\OurTeam\OurTeam;
use App\Models\Ecommerce\Outlet\Outlet;
use App\Models\Ecommerce\PopupDialog\PopupDialog;
use App\Models\Ecommerce\Reels\ReelsVideo;
use App\Models\Ecommerce\Review\Review;
use App\Models\Ecommerce\Slider\Slider;
use App\Models\Ecommerce\Warranty\Warranty;
use App\Models\Ecommerce\Warranty\WarrantyClaim;
use App\Models\Hrm\Announcement;
use App\Models\Hrm\Asset;
use App\Models\Hrm\AssetAssignment;
use App\Models\Hrm\AssetCategory;
use App\Models\Hrm\Attendance;
use App\Models\Hrm\AttendanceRequest;
use App\Models\Hrm\BreakTime;
use App\Models\Hrm\Department;
use App\Models\Hrm\Designation;
use App\Models\Hrm\EmployeeDocument;
use App\Models\Hrm\EmployeeLeave;
use App\Models\Hrm\EmployeeSalary;
use App\Models\Hrm\EmployeeStatus;
use App\Models\Hrm\Event;
use App\Models\Hrm\Holiday;
use App\Models\Hrm\LeaveRequest;
use App\Models\Hrm\LeaveType;
use App\Models\Hrm\Payrun;
use App\Models\Hrm\Payslip;
use App\Models\Hrm\WorkShift;
use App\Models\Landlord\Brand\Brand;
use App\Models\Landlord\Category\Category;
use App\Models\Pos\Blog\BlogCategory;
use App\Models\Pos\Blog\BlogPost;
use App\Models\Pos\Blog\BlogTag;
use App\Models\Pos\Care\Care;
use App\Models\Pos\CashTransfer\CashTransfer;
use App\Models\Pos\Chat\ChatLabel;
use App\Models\Pos\Chat\Team;
use App\Models\Pos\Contact\Contact;
use App\Models\Pos\Courier\CourierOrder;
use App\Models\Pos\DamageProduct\DamageProduct;
use App\Models\Pos\Expense\Expense;
use App\Models\Pos\Expense\ExpenseCategory;
use App\Models\Pos\Income\Income;
use App\Models\Pos\Income\IncomeCategory;
use App\Models\Pos\Investment\Investment;
use App\Models\Pos\Investment\InvestmentCategory;
use App\Models\Pos\Ledger\Ledger;
use App\Models\Pos\News\News;
use App\Models\Pos\OrderConfirmation\OrderConfirmation;
use App\Models\Pos\Page\Page;
use App\Models\Pos\Partners\OfflineCustomer;
use App\Models\Pos\Partners\Partners;
use App\Models\Pos\Product\Product;
use App\Models\Pos\Product\ProductVariant;
use App\Models\Pos\Product\VariantPrice;
use App\Models\Pos\Purchase\Purchase;
use App\Models\Pos\PurchaseReturn\PurchaseReturn;
use App\Models\Pos\Sale\Sale;
use App\Models\Pos\SaleReturn\SaleReturn;
use App\Models\Pos\SpecificationGroup\SpecificationGroup;
use App\Models\Pos\StockTransfer\StockTransfer;
use App\Models\Pos\Supplier\Supplier;
use App\Models\Pos\Telesale\Telesale;
use App\Models\Pos\Telesale\TelesaleResult;
use App\Models\Pos\Transaction\Transaction;
use App\Models\Pos\WhatsApp\WhatsAppTemplate;
use App\Models\Pos\Widget\Widget;
use App\Models\PreOwned\PreOwned;
use App\Models\Product\GiftProduct;
use App\Models\Role\Role;
use App\Models\SellDeviceRequest\SellDeviceRequest;
use App\Models\Setting\Setting;
use App\Models\Template\Template;
use App\Models\Tenant\Balance\AdvanceCredit;
use App\Models\Tenant\PaymentMethod\PaymentMethod;
use App\Models\Tenant\Tenant;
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
    | column that identifies one record, or "product" for the product it belongs
    | to. Set "changes" to false where the values themselves must stay private,
    | and "only" where a new or deleted one is already told by its parent.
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
        Attribute::class => ['label' => 'attribute', 'name' => 'name'],
        AttributeValue::class => ['label' => 'attribute value', 'name' => 'value'],
        CustomerLevel::class => ['label' => 'customer level', 'name' => 'name'],
        Customization::class => ['label' => 'customization', 'name' => 'name'],
        Career::class => ['label' => 'job opening', 'name' => 'heading'],
        CareerApplie::class => ['label' => 'job application', 'name' => 'name'],
        ContactMessage::class => ['label' => 'contact message', 'name' => 'subject'],
        Elite::class => ['label' => 'elite level', 'name' => 'status_name'],
        EmiBank::class => ['label' => 'EMI bank', 'name' => 'bank_name'],
        EmiTenure::class => ['label' => 'EMI plan', 'name' => 'id'],
        Faq::class => ['label' => 'question', 'name' => 'question'],
        FaqCategory::class => ['label' => 'question category', 'name' => 'name'],
        MediaFolder::class => ['label' => 'picture folder', 'name' => 'name'],
        Offer::class => ['label' => 'offer', 'name' => 'title'],
        OurTeam::class => ['label' => 'team page member', 'name' => 'name'],
        Outlet::class => ['label' => 'outlet', 'name' => 'name'],
        PopupDialog::class => ['label' => 'popup', 'name' => 'name'],
        ReelsVideo::class => ['label' => 'reel for', 'name' => 'product'],
        Review::class => ['label' => 'review of', 'name' => 'product'],
        Slider::class => ['label' => 'slider', 'name' => 'heading'],
        Warranty::class => ['label' => 'claim', 'name' => 'name'],
        WarrantyClaim::class => ['label' => 'warranty claim', 'name' => 'serial_number'],
        Announcement::class => ['label' => 'announcement', 'name' => 'title'],
        Asset::class => ['label' => 'asset', 'name' => 'asset_name'],
        AssetAssignment::class => ['label' => 'asset assignment', 'name' => 'id'],
        AssetCategory::class => ['label' => 'asset category', 'name' => 'name'],
        AttendanceRequest::class => ['label' => 'attendance request', 'name' => 'id'],
        BreakTime::class => ['label' => 'break', 'name' => 'name'],
        Department::class => ['label' => 'department', 'name' => 'name'],
        Designation::class => ['label' => 'designation', 'name' => 'name'],
        EmployeeDocument::class => ['label' => 'employee document', 'name' => 'name'],
        EmployeeLeave::class => ['label' => 'employee leave', 'name' => 'id'],
        EmployeeSalary::class => ['label' => 'employee salary', 'name' => 'id', 'changes' => false],
        EmployeeStatus::class => ['label' => 'employee status', 'name' => 'name'],
        Event::class => ['label' => 'event', 'name' => 'title'],
        Holiday::class => ['label' => 'holiday', 'name' => 'name'],
        LeaveType::class => ['label' => 'leave type', 'name' => 'name'],
        Payrun::class => ['label' => 'payrun', 'name' => 'name', 'changes' => false],
        Payslip::class => ['label' => 'payslip', 'name' => 'id', 'changes' => false],
        WorkShift::class => ['label' => 'work shift', 'name' => 'shift_name'],
        Brand::class => ['label' => 'brand', 'name' => 'name'],
        Category::class => ['label' => 'category', 'name' => 'name'],
        BlogCategory::class => ['label' => 'blog category', 'name' => 'name'],
        BlogPost::class => ['label' => 'blog post', 'name' => 'title'],
        BlogTag::class => ['label' => 'blog tag', 'name' => 'name'],
        Care::class => ['label' => 'care plan', 'name' => 'name'],
        ChatLabel::class => ['label' => 'chat label', 'name' => 'name'],
        Team::class => ['label' => 'chat team', 'name' => 'name'],
        CourierOrder::class => ['label' => 'courier order', 'name' => 'consignment_id'],
        ExpenseCategory::class => ['label' => 'expense category', 'name' => 'name'],
        IncomeCategory::class => ['label' => 'withdrawal category', 'name' => 'name'],
        InvestmentCategory::class => ['label' => 'deposit category', 'name' => 'name'],
        News::class => ['label' => 'news', 'name' => 'heading'],
        OrderConfirmation::class => ['label' => 'order confirmation', 'name' => 'customer_name'],
        Page::class => ['label' => 'page', 'name' => 'title'],
        OfflineCustomer::class => ['label' => 'offline customer', 'name' => 'name'],
        Partners::class => ['label' => 'partner', 'name' => 'name'],
        VariantPrice::class => ['label' => 'price of', 'name' => 'product', 'only' => ['updated']],
        SpecificationGroup::class => ['label' => 'specification group', 'name' => 'name'],
        Supplier::class => ['label' => 'supplier', 'name' => 'name'],
        TelesaleResult::class => ['label' => 'telesale result', 'name' => 'name'],
        WhatsAppTemplate::class => ['label' => 'WhatsApp template', 'name' => 'name'],
        Widget::class => ['label' => 'widget', 'name' => 'name'],
        PreOwned::class => ['label' => 'pre-owned', 'name' => 'product'],
        GiftProduct::class => ['label' => 'gift for', 'name' => 'product'],
        SellDeviceRequest::class => ['label' => 'sell request', 'name' => 'ad_title'],
        Template::class => ['label' => 'email template', 'name' => 'subject'],
        AdvanceCredit::class => ['label' => 'advance credit', 'name' => 'id'],
        Tenant::class => ['label' => 'shop', 'name' => 'name'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Everything else employees save
    |--------------------------------------------------------------------------
    |
    | When a request changes the database without any of the records above, the
    | history still gets one line, named after the table. These tables and
    | requests are not something an employee did.
    |
    */

    // Links between two records. Saving them is a change of the first one.
    'link_tables' => [
        'permission_role' => 'the permissions of a role',
        'role_user' => 'the role of a user',
        'tenant_user' => 'the shops of a user',
    ],

    'ignored_tables' => [
        'cache', 'cache_locks', 'failed_jobs', 'feed_*', 'job_batches', 'jobs', 'notifications',
        'password_reset_tokens', 'personal_access_tokens', 'sessions',
    ],

    'ignored_requests' => [
        'api/admin/broadcasting/*',
        'api/admin/feed/*',
        '*/chat-conversations/*/read',
        '*read-notifications*',
    ],

];
