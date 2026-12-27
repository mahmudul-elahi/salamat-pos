<?php

declare(strict_types=1);

namespace App\Enums;

enum FeedTypeEnum: string
{
    case ClosingBalance = 'closing_balance';
    case DepositStatus = 'deposit_status';
    case Sale = 'sale';
    case Purchase = 'purchase';
    case Payment = 'payment';
    case Deposit = 'deposit';
    case Withdraw = 'withdraw';
    case Activity = 'activity';

    public function group(): FeedGroupEnum
    {
        return match ($this) {
            self::ClosingBalance, self::DepositStatus => FeedGroupEnum::Shop,
            self::Activity => FeedGroupEnum::History,
            default => FeedGroupEnum::Notification,
        };
    }

    /**
     * The POS permission a person needs to see this kind of message, so the app
     * never shows more than the POS does. Without the one for activity, people only
     * see their own.
     */
    public function permission(): string
    {
        return match ($this) {
            self::ClosingBalance => 'view_daily_closings',
            self::DepositStatus, self::Deposit => 'view_investments',
            self::Sale => 'view_sales',
            self::Purchase => 'view_purchases',
            self::Payment => 'view_payments',
            self::Withdraw => 'view_incomes',
            self::Activity => 'view_employee_activity',
        };
    }
}
