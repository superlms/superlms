<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Every class list and class picker (admin, accounts, super admin and the
 * app's API) lists classes the way the Standard page does — its Order, then
 * as added — through Standard::inClassOrder(), never by id or by name.
 */
class ClassListOrderTest extends TestCase
{
    public function test_no_class_list_is_ordered_by_id_or_name(): void
    {
        $root = dirname(__DIR__, 2);
        $offenders = [];

        foreach (['app/Livewire', 'app/Http/Controllers'] as $dir) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("{$root}/{$dir}"));
            foreach ($files as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $code = file_get_contents($file->getPathname());
                // Each Standard query up to the call that fetches it (looked for
                // from every Standard::, so one never hides inside another's match).
                preg_match_all('/(?<![A-Za-z])(?=(Standard::(?:where|query|with)\b.*?->(?:get|pluck|paginate|first|count|exists|max|value|find|findOrFail)\())/s', $code, $m);
                foreach ($m[1] as $chain) {
                    $chain = self::ownCalls(preg_replace('/\s+/', '', $chain));
                    $chain = str_replace("->orderBy('order')->orderBy('id')", '', $chain);
                    if (preg_match("/->orderBy\\('(id|name)'\\)/", $chain)) {
                        $offenders[] = substr($file->getPathname(), strlen($root) + 1) . ': ' . preg_replace('/\s+/', ' ', substr($chain, 0, 120));
                    }
                }
            }
        }

        $this->assertSame([], $offenders);
    }

    /** Sections are listed by name: theirs is not the classes' order, the classes' own is. */
    public function test_only_the_classes_own_order_counts(): void
    {
        $bad = fn (string $chain) => (bool) preg_match("/->orderBy\\('(id|name)'\\)/", self::ownCalls($chain));

        $this->assertTrue($bad("Standard::where('organization_id',\$org)->orderBy('name')->get("));
        $this->assertTrue($bad("Standard::with(['sections'=>fn(\$q)=>\$q->orderBy('order')])->orderBy('id')->get("));
        $this->assertTrue($bad("Standard::query()->when(\$x,fn(\$q)=>\$q->orderBy('name'))->get("));

        $this->assertFalse($bad("Standard::with(['sections'=>fn(\$q)=>\$q->orderBy('name')])->inClassOrder()->get("));
        $this->assertFalse($bad("Standard::where('organization_id',\$org)->select('id'))->orderBy('name')->get("));
    }

    /**
     * A Standard query's own calls (no spaces): up to the bracket that closes
     * it when it sits inside another query — whereIn('standard_id',
     * Standard::…->select('id')) — and without what it loads along,
     * with(['sections' => …]), whose order is the sections'.
     */
    private static function ownCalls(string $chain): string
    {
        $depth = 0;
        for ($i = 0, $length = strlen($chain); $i < $length; $i++) {
            if ($chain[$i] === '(') {
                $depth++;
            } elseif ($chain[$i] === ')' && --$depth < 0) {
                $chain = substr($chain, 0, $i);
                break;
            }
        }

        return preg_replace('/(?:::|->)with(\((?:[^()]++|(?1))*\))/', '', $chain);
    }
}
