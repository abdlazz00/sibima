<?php

namespace App\Services;

use App\Contracts\WorkflowEffect;
use App\Enums\AssetRequestStatus;
use App\Enums\AssetStatus;
use App\Enums\Kondisi;
use App\Enums\MutationStatus;
use App\Enums\MutationType;
use App\Models\Asset;
use App\Models\AssetHistory;
use App\Models\AssetMutation;
use App\Models\AssetRequest;
use App\Models\Pegawai;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AssetMutationEffect implements WorkflowEffect
{
    public function apply(Model $approvable): void
    {
        if (! $approvable instanceof AssetMutation) {
            throw new InvalidArgumentException('Effect ini hanya berlaku untuk model AssetMutation.');
        }

        DB::transaction(function () use ($approvable) {
            $locked = AssetMutation::whereKey($approvable->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== MutationStatus::Pending) {
                throw new InvalidArgumentException('Mutasi ini sudah diproses dan tidak lagi menunggu persetujuan.');
            }

            $locked->load(['items.originHolder', 'originUnit', 'destinationUnit']);

            $assets = Asset::whereIn('id', $locked->items->pluck('asset_id'))
                ->with('currentHolder')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $targetHolderIds = $locked->items->pluck('target_holder_id')->filter()->unique()->values()->all();
            $validHolders = $targetHolderIds === []
                ? collect()
                : Pegawai::whereIn('id', $targetHolderIds)->get()->keyBy('id');

            foreach ($locked->items as $item) {
                $asset = $assets->get($item->asset_id);

                if ($asset !== null && $asset->kondisi === Kondisi::Hilang) {
                    throw new InvalidArgumentException("Aset \"{$asset->nama_aset}\" sudah dilaporkan hilang dan tidak dapat dimutasi.");
                }

                if ($asset === null || $asset->unit_id !== $locked->origin_unit_id || $asset->status !== AssetStatus::DalamProses) {
                    $name = $asset?->nama_aset ?? "#{$item->asset_id}";
                    throw new InvalidArgumentException("Aset \"{$name}\" sudah tidak berada di unit asal atau tidak lagi dalam proses mutasi ini.");
                }

                if ($locked->jenis_mutasi === MutationType::Internal && $item->target_holder_id === null) {
                    throw new InvalidArgumentException("Pegawai pemegang tujuan untuk aset \"{$asset->nama_aset}\" sudah tidak tersedia.");
                }

                if ($item->target_holder_id !== null) {
                    $targetHolder = $validHolders->get($item->target_holder_id);
                    if ($targetHolder === null || $targetHolder->unit_id !== $locked->destination_unit_id) {
                        throw new InvalidArgumentException("Pegawai pemegang tujuan untuk aset \"{$asset->nama_aset}\" tidak lagi berada di unit tujuan ({$locked->destinationUnit->name}).");
                    }
                }
            }

            foreach ($locked->items as $item) {
                $asset = $assets->get($item->asset_id);
                $returned = $locked->jenis_mutasi === MutationType::Pengembalian;
                $previousHolder = $item->originHolder?->nama ?? $asset->currentHolder?->nama;

                $asset->update([
                    'unit_id' => $locked->destination_unit_id,
                    'current_holder_id' => $item->target_holder_id,
                    'status' => AssetStatus::Aktif,
                ]);

                AssetHistory::create([
                    'asset_id' => $asset->id,
                    'event' => $returned ? 'pengembalian' : 'mutasi',
                    'unit_id' => $locked->destination_unit_id,
                    'current_holder_id' => $item->target_holder_id,
                    'kondisi' => $asset->kondisi,
                    'user_id' => auth()->id() ?? $locked->created_by,
                    'keterangan' => $returned
                        ? 'Dikembalikan '.($previousHolder !== null ? "oleh {$previousHolder} " : '')."ke inventaris {$locked->destinationUnit->name}, No. {$locked->nomor_mutasi}. ".($item->catatan ?? '')
                        : "Mutasi {$locked->jenis_mutasi->label()} ({$locked->originUnit->name} -> {$locked->destinationUnit->name}) No. {$locked->nomor_mutasi}. ".($item->catatan ?? ''),
                ]);
            }

            $locked->update(['status' => MutationStatus::Approved]);
            $approvable->setRawAttributes($locked->getAttributes());

            AssetRequest::where('mutation_id', $locked->id)
                ->where('status', AssetRequestStatus::Approved)
                ->update([
                    'status' => AssetRequestStatus::Fulfilled,
                    'fulfilled_by' => auth()->id() ?? $locked->created_by,
                    'fulfilled_at' => now(),
                ]);
        });
    }
}
