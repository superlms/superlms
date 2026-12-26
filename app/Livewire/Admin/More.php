<?php

namespace App\Livewire\Admin;

use Livewire\Component;

class More extends Component
{
    /**
     * Tiles for items moved out of the main sidebar — keep titles + icons stable.
     * In the user's order (2026-11-25). A module the school lacks leaves no gap
     * (2026-12-25): the tiles that are left close up, six to a row, all one size. Profile is no tile: it is the
     * sidebar's user card at the bottom. Each is a
     * tile in the Quick Links look (2026-12-26).
     */
    public array $items = [
        // Messaging, notices, the front desk, logins and the boards.
        // The messaging wallet, and WhatsApp / email to the school's students and teachers.
        ['title' => 'Messaging',            'route' => 'admin.messaging',            'icon' => 'chat-bubble-left-right'],
        // A push notification to the school's students and teachers (2026-11-13; the Notification module's).
        ['title' => 'Push Notification',    'route' => 'admin.push-notification',    'icon' => 'megaphone'],
        // The visitor book, a student's gate pass, and complaints about students (2026-11-17).
        ['title' => 'Reception',            'route' => 'admin.reception',            'icon' => 'building-office'],
        ['title' => 'Gatepass',             'route' => 'admin.gatepass',             'icon' => 'ticket'],
        ['title' => 'Users',                'route' => 'admin.users',                'icon' => 'user-group'],
        // The Class 9–12 students and their details (2026-11-25), as the website's Boards login shows them.
        ['title' => 'Boards',               'route' => 'admin.boards',               'icon' => 'academic-cap'],

        // The office.
        ['title' => 'Admissions',           'route' => 'admin.admissions',           'icon' => 'user-plus'],
        ['title' => 'Website Data',         'route' => 'admin.website-data',         'icon' => 'globe-alt'],
        // Documents moved to the sidebar (under Lists); Exam Copy came here from it.
        ['title' => 'Exam Copy',            'route' => 'admin.exam-copy',            'icon' => 'document-text'],
        ['title' => 'Complaints',           'route' => 'admin.complaints',           'icon' => 'exclamation-circle'],
        ['title' => 'Contact Admin',        'route' => 'admin.contact-admin',        'icon' => 'chat-bubble-left'],
        ['title' => 'Setting',              'route' => 'admin.setting',              'icon' => 'cog-6-tooth'],

        // Rules, the app, and the policies.
        // Credit is no longer a tile here (2026-10-09); its page and route stay.
        ['title' => 'Rules & Regulation',   'route' => 'admin.rules-and-regulation', 'icon' => 'clipboard'],
        ['title' => 'About App',            'route' => 'admin.about-app',            'icon' => 'information-circle'],
        ['title' => 'Rate LMS',             'route' => 'admin.rate-lms',             'icon' => 'star'],
        ['title' => 'Terms & Conditions',   'route' => 'admin.terms-and-condition',  'icon' => 'document-text'],
        ['title' => 'Privacy Policy',       'route' => 'admin.privacy-policy',       'icon' => 'lock-closed'],
        ['title' => 'Terms Of Use',         'route' => 'admin.terms-of-use',         'icon' => 'document-text'],

        // Last — only for a school the Super Admin turned ITI on for (2026-12-25).
        ['title' => 'ITI',                  'route' => 'admin.iti',                  'icon' => 'wrench-screwdriver'],
    ];

    public $organization = null;

    public function mount(): void
    {
        $this->organization = request()->route('organization')
            ?? auth()->user()?->organization;

        $user = auth()->user();

        // A tile of a module the school has not been given is left out, as the
        // sidebar leaves it out. Every tile is a module since 2026-12-07
        // (config/modules.php), picked per school by the Super Admin.
        $this->items = array_values(array_filter(
            $this->items,
            fn (array $item) => \App\Support\ModuleAccess::allows($user?->organization, $item['route']),
        ));

        // Drop the tiles a sub-admin's permissions would bounce them straight
        // back off.
        if ($user?->role === 'sub-admin') {
            $this->items = array_values(array_filter(
                $this->items,
                fn (array $item) => $user->canAccessAdminRoute($item['route']),
            ));
        }
    }

    public function render()
    {
        return view('livewire.admin.more');
    }
}
