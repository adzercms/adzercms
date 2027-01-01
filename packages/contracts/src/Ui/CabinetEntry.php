<?php

declare(strict_types=1);

namespace AdzerCMS\Contracts\Ui;

enum CabinetEntry: string
{
    case Home = 'home';
    case Landing = 'landing';
    case Notices = 'notices';
    case NoticesLatest = 'notices_latest';
    case Profile = 'profile';
    case Contacts = 'contacts';
    case Security = 'security';
    case Theme = 'theme';
    case Login = 'login';
    case Register = 'register';
    case RegisterConfirm = 'register_confirm';
    case Forgot = 'forgot';
    case PasswordChange = 'password_change';
    case Deletion = 'deletion';
    case ContactConfirm = 'contact_confirm';
    case ContactRelease = 'contact_release';
    case ContactRevert = 'contact_revert';
    case ContactVerify = 'contact_verify';
    case Unsubscribe = 'unsubscribe';

    public function route(): string
    {
        return match ($this) {
            self::Home => 'cabinet_account',
            self::Landing => 'cabinet_landing',
            self::Notices => 'cabinet_notices',
            self::NoticesLatest => 'cabinet_notices_latest',
            self::Profile, self::Contacts, self::Security => 'cabinet_profile',
            self::Theme => 'cabinet_profile_theme',
            self::Login => 'cabinet_login',
            self::Register => 'cabinet_register',
            self::RegisterConfirm => 'cabinet_register_confirm',
            self::Forgot => 'cabinet_forgot',
            self::PasswordChange => 'cabinet_password_change',
            self::Deletion => 'cabinet_delete',
            self::ContactConfirm => 'cabinet_contact_confirm',
            self::ContactRelease => 'cabinet_contact_release',
            self::ContactRevert => 'cabinet_contact_revert',
            self::ContactVerify => 'cabinet_contact_verify',
            self::Unsubscribe => 'cabinet_unsubscribe',
        };
    }

    /** @return array<string, string> */
    public function parameters(): array
    {
        return match ($this) {
            self::Contacts, self::Security => ['tab' => $this->value],
            default => [],
        };
    }
}
