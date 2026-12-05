<?php

namespace App\Enums;

enum GymStaffRoleEnum: string
{
    case MANAGER = 'manager';
    case RECEPTION = 'reception';

    /**
     * Permissions a new staff member of this role starts with; the owner can change them per member.
     */
    public function defaultPermissions(): array
    {
        return match ($this) {
            self::RECEPTION => [StaffPermissionEnum::CONFIRM_ENTRY_CASH->value, StaffPermissionEnum::CONFIRM_FREEZE_RESALE->value],
            self::MANAGER   => StaffPermissionEnum::values(),
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Translated label for API responses and the dashboard.
     */
    public function label(): string
    {
        return __('enums.' . $this->value);
    }
}
