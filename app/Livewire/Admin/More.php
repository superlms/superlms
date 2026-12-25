<?php

namespace App\Livewire\Admin;

use Livewire\Component;

class More extends Component
{
    /**
     * Tiles for items moved out of the main sidebar — keep titles + icons stable.
     * In the user's order (2026-11-25). A module the school lacks leaves no gap
     * (2026-12-25): the tiles that are left close up and share the rows evenly,
     * each row filling the width (perRow). Profile is no tile: it is the
     * sidebar's user card at the bottom. Each is a card in Transport's look:
     * art = its drawing (_partials/tile-art), tint = the colour behind it.
     */
    public array $items = [
        // Messaging, notices, the front desk, logins and the boards.
        // The messaging wallet, and WhatsApp / email to the school's students and teachers.
        ['title' => 'Messaging',            'route' => 'admin.messaging',            'icon' => 'chat-bubble-left-right',
         'art' => 'messaging', 'tint' => '#e2f6e8', 'desc' => 'WhatsApp, SMS and email'],
        // A push notification to the school's students and teachers (2026-11-13; the Notification module's).
        ['title' => 'Push Notification',    'route' => 'admin.push-notification',    'icon' => 'megaphone',
         'art' => 'push', 'tint' => '#e1edff', 'desc' => 'Alerts on the mobile app'],
        // The visitor book, a student's gate pass, and complaints about students (2026-11-17).
        ['title' => 'Reception',            'route' => 'admin.reception',            'icon' => 'building-office',
         'art' => 'reception', 'tint' => '#ece9fb', 'desc' => 'Visitor book at the front desk'],
        ['title' => 'Gatepass',             'route' => 'admin.gatepass',             'icon' => 'ticket',
         'art' => 'gatepass', 'tint' => '#fff4d1', 'desc' => 'Passes to leave the campus'],
        ['title' => 'Users',                'route' => 'admin.users',                'icon' => 'user-group',
         'art' => 'users', 'tint' => '#dcf5f0', 'desc' => 'Staff logins and their access'],
        // The Class 9–12 students and their details (2026-11-25), as the website's Boards login shows them.
        ['title' => 'Boards',               'route' => 'admin.boards',               'icon' => 'academic-cap',
         'art' => 'boards', 'tint' => '#fff0d6', 'desc' => 'Class 9–12 board details'],

        // The office.
        ['title' => 'Admissions',           'route' => 'admin.admissions',           'icon' => 'user-plus',
         'art' => 'admissions', 'tint' => '#dcf5f0', 'desc' => 'New admission requests'],
        ['title' => 'Website Data',         'route' => 'admin.website-data',         'icon' => 'globe-alt',
         'art' => 'website', 'tint' => '#e1edff', 'desc' => 'What your website shows'],
        // Documents moved to the sidebar (under Lists); Exam Copy came here from it.
        ['title' => 'Exam Copy',            'route' => 'admin.exam-copy',            'icon' => 'document-text',
         'art' => 'exam_copy', 'tint' => '#ece9fb', 'desc' => 'Checked answer sheets'],
        ['title' => 'Complaints',           'route' => 'admin.complaints',           'icon' => 'exclamation-circle',
         'art' => 'complaints', 'tint' => '#ffe9dc', 'desc' => 'Complaints about students'],
        ['title' => 'Contact Admin',        'route' => 'admin.contact-admin',        'icon' => 'chat-bubble-left',
         'art' => 'contact', 'tint' => '#e9f3dc', 'desc' => 'Write to the Super LMS team'],
        ['title' => 'Setting',              'route' => 'admin.setting',              'icon' => 'cog-6-tooth',
         'art' => 'setting', 'tint' => '#eaf1ef', 'desc' => 'Biometric attendance timings'],

        // Rules, the app, and the policies.
        // Credit is no longer a tile here (2026-10-09); its page and route stay.
        ['title' => 'Rules & Regulation',   'route' => 'admin.rules-and-regulation', 'icon' => 'clipboard',
         'art' => 'rules', 'tint' => '#dcf5f0', 'desc' => 'Rules the school follows'],
        ['title' => 'About App',            'route' => 'admin.about-app',            'icon' => 'information-circle',
         'art' => 'about_app', 'tint' => '#e1edff', 'desc' => 'About the Super LMS app'],
        ['title' => 'Rate LMS',             'route' => 'admin.rate-lms',             'icon' => 'star',
         'art' => 'rate', 'tint' => '#fff4d1', 'desc' => 'Rate and review the LMS'],
        ['title' => 'Terms & Conditions',   'route' => 'admin.terms-and-condition',  'icon' => 'document-text',
         'art' => 'terms', 'tint' => '#ffe9dc', 'desc' => 'Terms you have agreed to'],
        ['title' => 'Privacy Policy',       'route' => 'admin.privacy-policy',       'icon' => 'lock-closed',
         'art' => 'privacy', 'tint' => '#e6f6e4', 'desc' => 'How your data is kept safe'],
        ['title' => 'Terms Of Use',         'route' => 'admin.terms-of-use',         'icon' => 'document-text',
         'art' => 'terms_of_use', 'tint' => '#dcf5f0', 'desc' => 'How the LMS may be used'],

        // Last — only for a school the Super Admin turned ITI on for (2026-12-25).
        ['title' => 'ITI',                  'route' => 'admin.iti',                  'icon' => 'wrench-screwdriver',
         'art' => 'iti', 'tint' => '#ffeeda', 'desc' => 'ITI students, fees and trades'],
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

        $i = 0;
        foreach (self::perRow(count($this->items)) as $n) {
            for ($k = 0; $k < $n; $k++) {
                $this->items[$i++]['cols'] = $n;
            }
        }
    }

    /**
     * How many tiles each row holds on a wide screen: no more than four, as
     * Transport's cards, and as even as they come, so no row ends in empty places
     * (17 → 4, 4, 3, 3, 3; 19 → 4, 4, 4, 4, 3).
     *
     * @return list<int>
     */
    public static function perRow(int $tiles, int $max = 4): array
    {
        if ($tiles < 1) {
            return [];
        }
        $rows = (int) ceil($tiles / $max);
        $each = intdiv($tiles, $rows);
        $more = $tiles % $rows;

        return array_map(fn (int $r) => $each + ($r < $more ? 1 : 0), range(0, $rows - 1));
    }

    public function render()
    {
        return view('livewire.admin.more');
    }
}
