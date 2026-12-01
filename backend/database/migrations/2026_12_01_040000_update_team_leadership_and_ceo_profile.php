<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cms_documents')) {
            return;
        }

        $row = DB::table('cms_documents')->where('section', 'team')->first();
        if (! $row || empty($row->published_payload)) {
            return;
        }

        $seedPath = database_path('seeders/data/team.json');
        if (! is_file($seedPath)) {
            return;
        }

        $seed = json_decode((string) file_get_contents($seedPath), true);
        if (! is_array($seed) || ! is_array($seed['members'] ?? null)) {
            return;
        }

        $cSuiteOrder = ['feiswal-dindi-onyango', 'role-cto', 'role-coo', 'role-cmo', 'role-cfo'];
        $seedById = [];
        foreach ($seed['members'] as $member) {
            if (is_array($member) && ! empty($member['id'])) {
                $seedById[$member['id']] = $member;
            }
        }

        $transform = function (array $doc) use ($cSuiteOrder, $seedById): array {
            $existing = is_array($doc['members'] ?? null) ? $doc['members'] : [];
            $existingById = [];
            foreach ($existing as $entry) {
                if (is_array($entry) && ! empty($entry['id'])) {
                    $existingById[$entry['id']] = $entry;
                }
            }

            $ordered = [];
            foreach ($cSuiteOrder as $id) {
                $seedEntry = $seedById[$id] ?? null;
                if (! $seedEntry) {
                    continue;
                }
                if ($id === 'feiswal-dindi-onyango') {
                    $priorImage = $existingById[$id]['image'] ?? '';
                    $ordered[] = array_merge($seedEntry, [
                        'image' => $priorImage !== '' ? $priorImage : ($seedEntry['image'] ?? ''),
                        'hidden' => false,
                        'vacant' => false,
                    ]);
                } elseif (isset($existingById[$id])) {
                    $ordered[] = $existingById[$id];
                } else {
                    $ordered[] = $seedEntry;
                }
            }

            foreach ($existing as $entry) {
                if (! is_array($entry)) {
                    continue;
                }
                $id = (string) ($entry['id'] ?? '');
                if (in_array($id, $cSuiteOrder, true)) {
                    continue;
                }
                if (! array_key_exists('hidden', $entry)) {
                    $entry['hidden'] = false;
                }
                if (! array_key_exists('vacant', $entry)) {
                    $entry['vacant'] = false;
                }
                $ordered[] = $entry;
            }

            $doc['members'] = $ordered;

            return $doc;
        };

        $published = json_decode((string) $row->published_payload, true);
        if (! is_array($published)) {
            return;
        }
        $nextPublished = $transform($published);
        $nextDraft = null;
        if (! empty($row->draft_payload)) {
            $decodedDraft = json_decode((string) $row->draft_payload, true);
            if (is_array($decodedDraft)) {
                $nextDraft = json_encode($transform($decodedDraft), JSON_THROW_ON_ERROR);
            }
        }

        $encodedPublished = json_encode($nextPublished, JSON_THROW_ON_ERROR);
        $nextVersion = ((int) ($row->published_version ?? 0)) + 1;

        DB::table('cms_documents')->where('section', 'team')->update([
            'published_payload' => $encodedPublished,
            'draft_payload' => $nextDraft,
            'published_version' => $nextVersion,
            'published_at' => now(),
            'updated_at' => now(),
        ]);

        if (Schema::hasTable('cms_revisions')) {
            DB::table('cms_revisions')->insert([
                'section' => 'team',
                'version' => $nextVersion,
                'summary' => 'Added C-suite leadership seats (CEO, CTO, COO, CMO, CFO) and updated CEO profile',
                'payload' => $encodedPublished,
                'author_id' => $row->published_by ?? null,
                'created_at' => now(),
            ]);
        }

        Cache::forget('yerh.cms.public.v2');
    }

    public function down(): void
    {
        // Data migration preserves existing CMS revisions; rollback via Content Studio revision history.
    }
};
