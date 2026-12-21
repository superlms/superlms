<?php

use App\Http\Controllers\PhonePeController;
use App\Livewire\AppLock;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

// PhonePe browser redirect target (registered early so the website's
// {organization} wildcard doesn't swallow it).
Route::get('/payment/return/{merchantOrderId}', [PhonePeController::class, 'paymentReturn'])
    ->name('phonepe.return');

// …and after approving a Fee Autopay mandate (App\Services\FeeAutopay).
Route::get('/autopay/return/{merchantOrderId}', [PhonePeController::class, 'autopayReturn'])
    ->name('autopay.return');

// ── Installable PWA entry points ──────────────────────────────────────────
// Each installed app (admin / super-admin / accounts) opens at its own
// start_url below. The panel still open in some window or tab → straight to
// that role's area. Opened afresh → a code mailed to the account that signed
// in on this device, and then in; a device nobody has signed in on → that
// role's login screen (see App\Livewire\AppLock). Registered before
// website.php so the {organization} wildcard doesn't swallow them.
Route::get('/app/admin', AppLock::class)
    ->defaults('panel', 'admin')
    ->name('pwa.admin');

Route::get('/app/superadmin', AppLock::class)
    ->defaults('panel', 'superadmin')
    ->name('pwa.superadmin');

Route::get('/app/accounts', AppLock::class)
    ->defaults('panel', 'accounts')
    ->name('pwa.accounts');

// Role-specific web-app manifests (correct MIME). Each role installs as its own
// separate app with its OWN scope, so installing one (e.g. admin) doesn't make
// the browser treat the whole site as that app — the other roles stay usable in
// the browser and installable on their own.
//   - admin      → scope /{org}/~/ (needs the logged-in org; manifest is fetched
//                   with credentials so we can read it), /~/ while logged out
//   - accounts   → scope /accounts/~/
//   - superadmin → scope /superadmin/~/
//   - site       → scope /
// Bump $idVersion if an install ever gets "stuck" on a device.
Route::get('/pwa/manifest/{role}', function (string $role) {
    $idVersion = 'v4';
    $u = auth('admin')->user();

    // Asked from a window of an installed School Admin app: that app's own
    // manifest — its school's, or the one installed from the login screen —
    // whoever is signed in there now.
    $org = $u?->organization_id;
    if ($role === 'admin' && ($appMount = \App\Support\AppWindow::mount()) !== null) {
        $org = preg_match('#^/(\d+)/~$#', $appMount, $m) ? (int) $m[1] : null;
    }

    // Each app lives under a mount of its own (App\Support\AppWindow), and that
    // is its scope: no two apps share a scope, so the browser never takes one
    // for another, and none of them covers the pages of a browser tab.
    $mount = null;

    if ($role === 'admin') {
        if ($org) {
            $name     = 'SuperLMS Admin';
            $short    = 'Admin';
            $id       = '/pwa/admin-' . $org;
            // This school's own opening page, so the shortcut stays pinned to this
            // school even if the shared admin-guard session later gets flipped to
            // another school (e.g. via super-admin "login as school" in a browser
            // tab) — see admin.launch. Still signed, as the shortcuts already
            // installed are; the signature itself no longer opens anything.
            $start    = URL::signedRoute('admin.launch', ['organization' => $org], null, false);
            $mount    = \App\Support\AppWindow::launchMount('admin', $org);
        } else {
            $name  = 'SuperLMS Admin';
            $short = 'Admin';
            $id    = '/pwa/admin';
            $start = route('pwa.admin', [], false);
            $mount = \App\Support\AppWindow::launchMount('admin');
        }
    } elseif ($role === 'accounts') {
        $name  = 'SuperLMS Accounts';
        $short = 'Accounts';
        $id    = '/pwa/accounts';
        $start = route('accounts.launch', [], false);
        $mount = \App\Support\AppWindow::launchMount('accounts');
    } elseif ($role === 'superadmin') {
        $name  = 'SuperLMS Super Admin';
        $short = 'Super';
        $id    = '/pwa/superadmin';
        $start = route('pwa.superadmin', [], false);
        $mount = \App\Support\AppWindow::launchMount('superadmin');
    } else {
        $name  = 'SuperLMS';
        $short = 'SuperLMS';
        $id    = '/pwa/site';
        $start = '/';
        $scope = '/';
    }

    if ($mount) {
        $start = \App\Support\AppWindow::mounted($start, $mount);
        $scope = $mount . '/';
    }

    $manifest = [
        'name'             => $name,
        'short_name'       => $short,
        'id'               => $id . '/' . $idVersion,
        'start_url'        => $start,
        'scope'            => $scope,
        'display'          => 'standalone',
        'display_override' => ['standalone', 'minimal-ui'],
        'orientation'      => 'any',
        'background_color' => '#ffffff',
        'theme_color'      => '#4f46e5',
        'icons'            => [
            ['src' => '/website-image/Logo.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => '/website-image/Logo.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ],
    ];

    return response(json_encode($manifest, JSON_UNESCAPED_SLASHES))
        ->header('Content-Type', 'application/manifest+json')
        // Per-user (admin org) — never let a shared cache serve one org's manifest to another.
        ->header('Cache-Control', 'private, no-store');
})->name('pwa.manifest');

// Built-in subject icons (public, immutable) — the SVG form of the tiles the
// admin panel draws inline, so the mobile apps can show the same artwork.
Route::get('/subject-icon/{key}', [\App\Http\Controllers\SubjectIconController::class, 'show'])
    ->where('key', '[a-z-]+')
    ->name('subject.icon');

// Chat attachments — private files served to the conversation's participants
// only (registered before website.php so the {organization} wildcard doesn't
// swallow it).
Route::get('/chat/attachment/{message}', [\App\Http\Controllers\Chat\AttachmentController::class, 'show'])
    ->whereNumber('message')
    ->name('chat.attachment');

// Voice / video calls in Messages: the ringing and what the two browsers need
// to find each other. Signed in to a panel is checked in the controller (each
// panel has its own guard). Before website.php, as the attachments above.
Route::controller(\App\Http\Controllers\Chat\CallController::class)->prefix('chat/calls')->group(function () {
    Route::get('poll', 'poll')->name('chat.calls.poll');
    Route::post('/', 'start')->middleware('throttle:20,1,chat-call-start')->name('chat.calls.start');
    Route::post('{call}/accept', 'accept')->whereNumber('call');
    Route::post('{call}/decline', 'decline')->whereNumber('call');
    Route::post('{call}/end', 'end')->whereNumber('call');
    Route::post('{call}/signal', 'signal')->whereNumber('call')->middleware('throttle:600,1,chat-call-signal');
});

// The LMS assistant's "download as PDF": the panel posts the ROWS of a table it
// has already shown, and gets the same table back as a file. Registered before
// website.php so the {organization} wildcard does not swallow it.
Route::post('/assistant/table-pdf', [\App\Http\Controllers\AssistantExportController::class, 'tablePdf'])
    ->name('assistant.table-pdf');

// A new student's or teacher's login and the app, opened from the WhatsApp
// welcome's "View details". Before website.php, whose {organization} wildcard
// would swallow it.
Route::get('/account-setup/{token}', [\App\Http\Controllers\AccountSetupController::class, 'show'])
    // Any last part: a wrong or cut-short link gets the page's own "does not
    // work" answer, not the site's bare 404.
    ->where('token', '[^/]{1,200}')
    ->middleware('throttle:30,1')
    ->name('account.setup');

// The app's download link in the SMS welcome (WelcomeSms): short, and fixed in
// the DLT templates, so the store link can change without new templates.
// Before website.php, whose {organization} wildcard would swallow it.
Route::get('/app', fn () => redirect()->away((string) config('services.whatsapp.app_url')))
    ->name('app.download');

// Caddy's question before it gets a certificate for a school's own domain:
// yes only for a published school website's (infra/lite/Caddyfile). Before
// website.php, whose {organization} wildcard would swallow it.
Route::get('/internal/tls-check', \App\Http\Controllers\TlsCheckController::class)
    ->middleware('throttle:600,1')
    ->name('internal.tls-check');

//SuperLMS Website (must be before admin — avoids {organization} wildcard swallowing /web/* routes)
require __DIR__.'/website.php';

// Super Admin
require __DIR__.'/super-admin.php';

//Admin School
require __DIR__.'/admin.php';

//Accounts Panel
require __DIR__.'/accounts.php';



