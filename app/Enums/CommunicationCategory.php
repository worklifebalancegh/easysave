<?php

namespace App\Enums;

enum CommunicationCategory: string
{
    case AccountSecurity = 'account_security';

    case AccountVerification = 'account_verification';

    case FinancialTransaction = 'financial_transaction';

    case ServiceAnnouncement = 'service_announcement';

    case SavingsReminders = 'savings_reminders';

    case SavingsProgress = 'savings_progress';

    case Marketing = 'marketing';

    case Education = 'education';

    public function isEssential(): bool
    {
        return match ($this) {

            self::AccountSecurity,
            self::AccountVerification,
            self::FinancialTransaction,
            self::ServiceAnnouncement => true,

            default => false,
        };
    }

    public function label(): string
    {
        return match ($this) {

            self::AccountSecurity =>
                'Account Security',

            self::AccountVerification =>
                'Account Verification',

            self::FinancialTransaction =>
                'Financial Transactions',

            self::ServiceAnnouncement =>
                'Important Service Announcements',

            self::SavingsReminders =>
                'Savings Reminders',

            self::SavingsProgress =>
                'Savings Progress Updates',

            self::Marketing =>
                'Products, Promotions & Marketing',

            self::Education =>
                'Financial Education',
        };
    }
}
