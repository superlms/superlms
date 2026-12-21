<?php

namespace App\Support;

use App\Models\Organization;
use App\Models\User;

/**
 * How a person is shown in Messages (list, open chat, forward, toasts, calls):
 * their picture.
 *
 *  - a school's admin: the school's logo;
 *  - a sub-admin / the accounts desk: their own photo, else the school's logo;
 *  - the Super Admin: the SuperLMS logo;
 *  - a sub super admin: their own photo, else the SuperLMS logo.
 *
 * With none of these the page draws the name's first letter.
 */
class ChatPerson
{
    /** @var array<int, array{name: ?string, logo: ?string}> this request's schools */
    private static array $schools = [];

    /**
     * The picture's address and whether it is a logo — a logo is shown whole,
     * a photo fills its circle.
     *
     * @return array{url: ?string, logo: bool}
     */
    public static function avatar(?User $user): array
    {
        $photo = trim((string) ($user?->image ?? '')) ?: null;
        $org   = (int) ($user?->organization_id ?? 0);

        return match ($user?->role) {
            'super-admin'           => ['url' => Platform::logoUrl(), 'logo' => true],
            'sub-super-admin'       => $photo ? ['url' => $photo, 'logo' => false] : ['url' => Platform::logoUrl(), 'logo' => true],
            'admin'                 => ($logo = self::school($org)['logo']) ? ['url' => $logo, 'logo' => true] : ['url' => $photo, 'logo' => false],
            'sub-admin', 'accounts' => $photo ? ['url' => $photo, 'logo' => false] : ['url' => self::school($org)['logo'], 'logo' => true],
            default                 => ['url' => $photo, 'logo' => false],
        };
    }

    /** Read these people's schools in one go, before their pictures are asked for one by one. */
    public static function warm(iterable $users): void
    {
        $ids = collect($users)->pluck('organization_id')->filter()->map(fn ($id) => (int) $id)->unique()
            ->reject(fn ($id) => isset(self::$schools[$id]))->values()->all();

        if ($ids) {
            self::load($ids);
        }
    }

    public static function schoolName(?int $organizationId): ?string
    {
        return self::school((int) $organizationId)['name'];
    }

    /** @return array{name: ?string, logo: ?string} */
    private static function school(int $id): array
    {
        if ($id <= 0) {
            return ['name' => null, 'logo' => null];
        }
        if (!isset(self::$schools[$id])) {
            self::load([$id]);
        }

        return self::$schools[$id];
    }

    private static function load(array $ids): void
    {
        $found = Organization::whereIn('id', $ids)->get(['id', 'name', 'logo'])->keyBy('id');

        foreach ($ids as $id) {
            self::$schools[$id] = [
                'name' => $found->get($id)?->name,
                'logo' => trim((string) ($found->get($id)?->logo ?? '')) ?: null,
            ];
        }
    }

    /** Forget what was read — a logo changed, or another request (tests, queue workers). */
    public static function flush(): void
    {
        self::$schools = [];
    }
}
