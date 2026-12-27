<?php

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;

/**
 * Idempotent, deterministic backfill of legacy welder references into the
 * new RQS identity and joint/file-link relations.
 */
final class LegacyWelderBackfill
{
    /**
     * @var array<string, object|null>
     */
    private array $welders = [];

    /**
     * @var array<string, string|null>
     */
    private array $rqsByWelder = [];

    /**
     * @return array{rqs_identity_updated: int, joints_linked: int, file_links_remapped: int, file_links_deduplicated: int}
     */
    public function run(): array
    {
        $this->welders = [];
        $this->rqsByWelder = [];

        $rqsIdentityUpdated = $this->backfillRqsIdentity();
        $jointsLinked = $this->backfillJoints();
        [$fileLinksRemapped, $fileLinksDeduplicated] = $this->backfillFileLinks();

        return [
            'rqs_identity_updated' => $rqsIdentityUpdated,
            'joints_linked' => $jointsLinked,
            'file_links_remapped' => $fileLinksRemapped,
            'file_links_deduplicated' => $fileLinksDeduplicated,
        ];
    }

    private function backfillRqsIdentity(): int
    {
        $updated = 0;

        $rqsRows = DB::table('rqs')
            ->whereNotNull('welder_id')
            ->orderBy('id')
            ->get(['id', 'tenant_id', 'welder_id', 'welder_name', 'sinete']);

        foreach ($rqsRows as $rqs) {
            $welder = $this->findWelder((string) $rqs->tenant_id, (string) $rqs->welder_id);

            if ($welder === null) {
                continue;
            }

            $changes = [];

            if ($this->isBlank($rqs->welder_name) && ! $this->isBlank($welder->name)) {
                $changes['welder_name'] = $welder->name;
            }

            if ($this->isBlank($rqs->sinete) && ! $this->isBlank($welder->sinete)) {
                $changes['sinete'] = $welder->sinete;
            }

            if ($changes !== []) {
                DB::table('rqs')->where('id', $rqs->id)->update($changes);
                $updated++;
            }
        }

        return $updated;
    }

    private function backfillJoints(): int
    {
        $linked = 0;

        $joints = DB::table('joints')
            ->whereNotNull('welder_id')
            ->whereNull('rqs_id')
            ->orderBy('id')
            ->get(['id', 'tenant_id', 'welder_id']);

        foreach ($joints as $joint) {
            $rqsId = $this->findRqsIdForWelder((string) $joint->tenant_id, (string) $joint->welder_id);

            if ($rqsId === null) {
                continue;
            }

            $updated = DB::table('joints')
                ->where('id', $joint->id)
                ->whereNull('rqs_id')
                ->update(['rqs_id' => $rqsId]);

            if ($updated > 0) {
                $linked++;
            }
        }

        return $linked;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function backfillFileLinks(): array
    {
        $remapped = 0;
        $deduplicated = 0;

        $links = DB::table('file_links')
            ->where('entity_type', 'welders')
            ->orderBy('id')
            ->get(['id', 'tenant_id', 'file_id', 'entity_id']);

        foreach ($links as $link) {
            $rqsId = $this->findRqsIdForWelder((string) $link->tenant_id, (string) $link->entity_id);

            if ($rqsId === null) {
                continue;
            }

            $duplicateExists = DB::table('file_links')
                ->where('tenant_id', $link->tenant_id)
                ->where('file_id', $link->file_id)
                ->where('entity_type', 'rqs')
                ->where('entity_id', $rqsId)
                ->where('id', '!=', $link->id)
                ->exists();

            if ($duplicateExists) {
                DB::table('file_links')->where('id', $link->id)->delete();
                $deduplicated++;

                continue;
            }

            DB::table('file_links')->where('id', $link->id)->update([
                'entity_type' => 'rqs',
                'entity_id' => $rqsId,
            ]);
            $remapped++;
        }

        return [$remapped, $deduplicated];
    }

    private function findWelder(string $tenantId, string $welderId): ?object
    {
        $key = $tenantId.'|'.$welderId;

        if (! array_key_exists($key, $this->welders)) {
            $this->welders[$key] = DB::table('welders')
                ->where('tenant_id', $tenantId)
                ->where('id', $welderId)
                ->first(['name', 'sinete']);
        }

        return $this->welders[$key];
    }

    private function findRqsIdForWelder(string $tenantId, string $welderId): ?string
    {
        $key = $tenantId.'|'.$welderId;

        if (array_key_exists($key, $this->rqsByWelder)) {
            return $this->rqsByWelder[$key];
        }

        $candidates = DB::table('rqs')
            ->where('tenant_id', $tenantId)
            ->where('welder_id', $welderId)
            ->whereNull('deleted_at')
            ->get(['id', 'status', 'expiration_date', 'issue_date', 'created_at'])
            ->all();

        if ($candidates === []) {
            $candidates = DB::table('rqs')
                ->where('tenant_id', $tenantId)
                ->where('welder_id', $welderId)
                ->get(['id', 'status', 'expiration_date', 'issue_date', 'created_at'])
                ->all();
        }

        if ($candidates === []) {
            $this->rqsByWelder[$key] = null;

            return null;
        }

        usort($candidates, function (object $left, object $right): int {
            $leftActive = ($left->status ?? null) === 'active' ? 1 : 0;
            $rightActive = ($right->status ?? null) === 'active' ? 1 : 0;

            if ($leftActive !== $rightActive) {
                return $rightActive <=> $leftActive;
            }

            foreach (['expiration_date', 'issue_date', 'created_at'] as $field) {
                $comparison = $this->compareNullableDescending($left->{$field} ?? null, $right->{$field} ?? null);

                if ($comparison !== 0) {
                    return $comparison;
                }
            }

            return strcmp((string) $left->id, (string) $right->id);
        });

        $this->rqsByWelder[$key] = (string) $candidates[0]->id;

        return $this->rqsByWelder[$key];
    }

    private function compareNullableDescending(mixed $left, mixed $right): int
    {
        $leftBlank = $this->isBlank($left === null ? null : (string) $left);
        $rightBlank = $this->isBlank($right === null ? null : (string) $right);

        if ($leftBlank && $rightBlank) {
            return 0;
        }

        if ($leftBlank) {
            return 1;
        }

        if ($rightBlank) {
            return -1;
        }

        return strcmp((string) $right, (string) $left);
    }

    private function isBlank(mixed $value): bool
    {
        return $value === null || trim((string) $value) === '';
    }
}
