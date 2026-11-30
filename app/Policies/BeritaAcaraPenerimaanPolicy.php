<?php

namespace App\Policies;

use App\Enums\BeritaAcaraStatus;
use App\Models\BeritaAcaraPenerimaan;
use App\Models\User;
use App\Services\ApprovalWorkflowService;

class BeritaAcaraPenerimaanPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('penerimaan.view');
    }

    public function view(User $user, BeritaAcaraPenerimaan $beritaAcara): bool
    {
        if ($beritaAcara->status === BeritaAcaraStatus::Draft) {
            return $this->inDraftScope($user, $beritaAcara)
                && $user->hasAnyPermission(['penerimaan.create', 'penerimaan.update', 'penerimaan.delete']);
        }

        if ($user->can('penerimaan.view') && $user->canAccessUnit($beritaAcara->unit)) {
            return true;
        }

        if ($beritaAcara->created_by === $user->id && $user->can('penerimaan.create')) {
            return true;
        }

        return app(ApprovalWorkflowService::class)->canInspect($user, $beritaAcara->approvalRequest);
    }

    public function create(User $user): bool
    {
        if (! $user->can('penerimaan.create')) {
            return false;
        }

        return $user->unit_id !== null || $user->accessibleUnitIds() === null;
    }

    public function update(User $user, BeritaAcaraPenerimaan $beritaAcara): bool
    {
        return $beritaAcara->status === BeritaAcaraStatus::Draft
            && $user->can('penerimaan.update')
            && $this->inDraftScope($user, $beritaAcara);
    }

    public function delete(User $user, BeritaAcaraPenerimaan $beritaAcara): bool
    {
        return $beritaAcara->status === BeritaAcaraStatus::Draft
            && $user->can('penerimaan.delete')
            && $this->inDraftScope($user, $beritaAcara);
    }

    private function inDraftScope(User $user, BeritaAcaraPenerimaan $beritaAcara): bool
    {
        // Draft hanya milik pembuat atau rekan satu unit; approver lintas unit tidak otomatis melihat draft orang lain.
        if ($beritaAcara->created_by === $user->id) {
            return true;
        }

        return $user->unit_id !== null && $user->unit_id === $beritaAcara->unit_id;
    }
}
