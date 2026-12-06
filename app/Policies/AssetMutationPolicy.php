<?php

namespace App\Policies;

use App\Models\AssetMutation;
use App\Models\Unit;
use App\Models\User;
use App\Services\ApprovalWorkflowService;

class AssetMutationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('mutasi.view');
    }

    public function view(User $user, AssetMutation $mutation): bool
    {
        $accessibleUnitIds = $user->accessibleUnitIds();
        $inScope = $accessibleUnitIds === null
            || in_array($mutation->origin_unit_id, $accessibleUnitIds, true)
            || in_array($mutation->destination_unit_id, $accessibleUnitIds, true);

        if ($user->can('mutasi.view') && $inScope) {
            return true;
        }

        if ($mutation->created_by === $user->id && $user->can('mutasi.create')) {
            return true;
        }

        return app(ApprovalWorkflowService::class)->canInspect($user, $mutation->approvalRequest);
    }

    public function create(User $user, ?Unit $originUnit = null): bool
    {
        if (! $user->can('mutasi.create')) {
            return false;
        }

        if ($originUnit === null) {
            return true;
        }

        return $user->canAccessUnit($originUnit);
    }
}
