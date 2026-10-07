<?php

declare(strict_types=1);

namespace Application\Network\Opportunities\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Block and connection facts between two members, read from the `connections`
 * table the Network context owns. Blocks win over everything: blocked members
 * never see each other's opportunities, responses or match suggestions.
 */
final class PairRelations
{
    public function blocked(int $a, int $b): bool
    {
        return $this->pair($a, $b)->where('status', 'blocked')->exists();
    }

    public function connected(int $a, int $b): bool
    {
        return $this->pair($a, $b)->where('status', 'accepted')->exists();
    }

    /** The accepted connection id between the two members, if any. */
    public function acceptedConnectionId(int $a, int $b): ?int
    {
        $id = $this->pair($a, $b)->where('status', 'accepted')->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Rows whose `$column` user is not in a blocked pair with the viewer.
     *
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<T>  $query
     * @return Builder<T>
     */
    public function excludeBlocked(Builder $query, string $column, int $viewerId): Builder
    {
        return $query->whereNotExists(function ($q) use ($column, $viewerId): void {
            $q->select(DB::raw(1))->from('connections as blk')
                ->where('blk.status', 'blocked')
                ->where(function ($w) use ($column, $viewerId): void {
                    $w->where(fn ($x) => $x->where('blk.requester_id', $viewerId)->whereColumn('blk.addressee_id', $column))
                        ->orWhere(fn ($x) => $x->where('blk.addressee_id', $viewerId)->whereColumn('blk.requester_id', $column));
                });
        });
    }

    /**
     * Correlated "the viewer is connected to `$column`" condition.
     *
     * @param  \Illuminate\Database\Query\Builder  $q
     */
    public function connectedTo($q, string $column, int $viewerId): void
    {
        $q->select(DB::raw(1))->from('connections as cn')
            ->where('cn.status', 'accepted')
            ->where(function ($w) use ($column, $viewerId): void {
                $w->where(fn ($x) => $x->where('cn.requester_id', $viewerId)->whereColumn('cn.addressee_id', $column))
                    ->orWhere(fn ($x) => $x->where('cn.addressee_id', $viewerId)->whereColumn('cn.requester_id', $column));
            });
    }

    private function pair(int $a, int $b): \Illuminate\Database\Query\Builder
    {
        return DB::table('connections')->where(function ($w) use ($a, $b): void {
            $w->where(fn ($x) => $x->where('requester_id', $a)->where('addressee_id', $b))
                ->orWhere(fn ($x) => $x->where('requester_id', $b)->where('addressee_id', $a));
        });
    }
}
