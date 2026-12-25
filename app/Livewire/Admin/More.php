<?php

namespace App\Livewire\Admin;

use Livewire\Component;

class More extends Component
{
    /**
     * Tiles for items moved out of the main sidebar — keep titles + icons stable.
     * In the user's order (2026-11-25). A module the school lacks leaves no gap
     * (2026-12-25): the tiles that are left close up, four to a row, all one size. Profile is no tile: it is the
     * sidebar's user card at the bottom. Each is a card in Transport's look:
     * art = its drawing (_partials/tile-art), desc = the line under it.
     */
    public array $items = [
        // Messaging, notices, the front desk, logins and the boards.
        // The messaging wallet, and WhatsApp / email to the school's students and teachers.
        ['title' => 'Messaging',            'route' => 'admin.messaging',            'icon' => 'chat-bubble-left-right',
         'art' => 'messaging', 'desc' => 'WhatsApp, SMS and email'],
        // A push notification to the school's students and teachers (2026-11-13; the Notification module's).
        ['title' => 'Push Notification',    'route' => 'admin.push-notification',    'icon' => 'megaphone',
         'art' => 'push', 'desc' => 'Alerts on the mobile app'],
        // The visitor book, a student's gate pass, and complaints about students (2026-11-17).
        ['title' => 'Reception',            'route' => 'admin.reception',            'icon' => 'building-office',
         'art' => 'reception', 'desc' => 'Visitor book at the front desk'],
        ['title' => 'Gatepass',             'route' => 'admin.gatepass',             'icon' => 'ticket',
         'art' => 'gatepass', 'desc' => 'Passes to leave the campus'],
        ['title' => 'Users',                'route' => 'admin.users',                'icon' => 'user-group',
         'art' => 'users', 'desc' => 'Staff logins and their access'],
        // The Class 9–12 students and their details (2026-11-25), as the website's Boards login shows them.
        ['title' => 'Boards',               'route' => 'admin.boards',               'icon' => 'academic-cap',
         'art' => 'boards', 'desc' => 'Class 9–12 board details'],

        // The office.
        ['title' => 'Admissions',           'route' => 'admin.admissions',           'icon' => 'user-plus',
         'art' => 'admissions', 'desc' => 'New admission requests'],
        ['title' => 'Website Data',         'route' => 'admin.website-data',         'icon' => 'globe-alt',
         'art' => 'website', 'desc' => 'What your website shows'],
        // Documents moved to the sidebar (under Lists); Exam Copy came here from it.
        ['title' => 'Exam Copy',            'route' => 'admin.exam-copy',            'icon' => 'document-text',
         'art' => 'exam_copy', 'desc' => 'Checked answer sheets'],
        ['title' => 'Complaints',           'route' => 'admin.complaints',           'icon' => 'exclamation-circle',
         'art' => 'complaints', 'desc' => 'Complaints about students'],
        ['title' => 'Contact Admin',        'route' => 'admin.contact-admin',        'icon' => 'chat-bubble-left',
         'art' => 'contact', 'desc' => 'Write to the Super LMS team'],
        ['title' => 'Setting',              'route' => 'admin.setting',              'icon' => 'cog-6-tooth',
         'art' => 'setting', 'desc' => 'Biometric attendance timings'],

        // Rules, the app, and the policies.
        // Credit is no longer a tile here (2026-10-09); its page and route stay.
        ['title' => 'Rules & Regulation',   'route' => 'admin.rules-and-regulation', 'icon' => 'clipboard',
         'art' => 'rules', 'desc' => 'Rules the school follows'],
        ['title' => 'About App',            'route' => 'admin.about-app',            'icon' => 'information-circle',
         'art' => 'about_app', 'desc' => 'About the Super LMS app'],
        ['title' => 'Rate LMS',             'route' => 'admin.rate-lms',             'icon' => 'star',
         'art' => 'rate', 'desc' => 'Rate and review the LMS'],
        ['title' => 'Terms & Conditions',   'route' => 'admin.terms-and-condition',  'icon' => 'document-text',
         'art' => 'terms', 'desc' => 'Terms you have agreed to'],
        ['title' => 'Privacy Policy',       'route' => 'admin.privacy-policy',       'icon' => 'lock-closed',
         'art' => 'privacy', 'desc' => 'How your data is kept safe'],
        ['title' => 'Terms Of Use',         'route' => 'admin.terms-of-use',         'icon' => 'document-text',
         'art' => 'terms_of_use', 'desc' => 'How the LMS may be used'],

        // Last — only for a school the Super Admin turned ITI on for (2026-12-25).
        ['title' => 'ITI',                  'route' => 'admin.iti',                  'icon' => 'wrench-screwdriver',
         'art' => 'iti', 'desc' => 'ITI students, fees and trades'],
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
