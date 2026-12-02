<?php

namespace App\Support;

class Roles
{
    public const ADMIN = 'Admin';

    public const SUPPLY_OFFICER = 'Supply Officer';

    public const PROPERTY_CUSTODIAN = 'Property Custodian';

    public const ACCOUNTING = 'Accounting Staff';

    public const REQUESTER = 'Requesting Officer';

    public const LEGACY_REQUESTER = 'Department Head/Requesting Officer';

    public const AUDITOR = 'Auditor';

    public const APPROVER = 'Approving Authority';

    public static function seededRoles(): array
    {
        return [self::ADMIN, self::SUPPLY_OFFICER, self::PROPERTY_CUSTODIAN, self::ACCOUNTING,
            self::REQUESTER, self::AUDITOR, self::APPROVER];
    }

    public static function viewRoles(): array
    {
        $roles = [self::ADMIN, self::SUPPLY_OFFICER, self::PROPERTY_CUSTODIAN, self::REQUESTER,
            self::LEGACY_REQUESTER, self::AUDITOR, self::APPROVER];
        if (config('spms.accounting_enabled', false)) {
            $roles[] = self::ACCOUNTING;
        }

        return $roles;
    }

    public static function supplyOfficeRoles(): array
    {
        return [self::ADMIN, self::SUPPLY_OFFICER, self::PROPERTY_CUSTODIAN];
    }

    public static function supplyTransactionRoles(): array
    {
        return [self::ADMIN, self::SUPPLY_OFFICER];
    }

    public static function requesterRoles(): array
    {
        return [self::REQUESTER, self::LEGACY_REQUESTER];
    }

    public static function manageDepreciationRoles(): array
    {
        $roles = self::supplyOfficeRoles();
        if (config('spms.accounting_enabled', false)) {
            $roles[] = self::ACCOUNTING;
        }

        return $roles;
    }

    public static function settingsActorRoles(): array
    {
        return self::manageDepreciationRoles();
    }

    public static function reportRoles(): array
    {
        $roles = [...self::supplyOfficeRoles(), self::AUDITOR];
        if (config('spms.accounting_enabled', false)) {
            $roles[] = self::ACCOUNTING;
        }

        return $roles;
    }

    public static function auditRoles(): array
    {
        return [self::ADMIN, self::AUDITOR];
    }
}
