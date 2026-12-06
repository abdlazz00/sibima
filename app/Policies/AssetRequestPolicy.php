<?php

namespace App\Policies;

use App\Enums\AssetRequestType;
use App\Models\AssetRequest;
use App\Models\User;
use App\Services\ApprovalWorkflowService;
use App\Services\AssetRequestService;

class AssetRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('permohonan.view');
    }

    public function view(User $user, AssetRequest $request): bool
    {
        if ($user->can('permohonan.view') && $user->canAccessUnit($request->unit)) {
            return true;
        }

        if ($request->jenis === AssetRequestType::Unit
            && $user->can('permohonan.fulfill')
            && $user->unit_id !== null
            && $request->unit->parent_id === $user->unit_id) {
            return true;
        }

        if ($request->created_by === $user->id && $user->can('permohonan.create')) {
            return true;
        }

        return app(ApprovalWorkflowService::class)->canInspect($user, $request->approvalRequest);
    }

    public function create(User $user): bool
    {
        return $user->can('permohonan.create')
            && ($user->unit_id !== null || $user->accessibleUnitIds() === null);
    }

    public function fulfill(User $user, AssetRequest $request): bool
    {
        return app(AssetRequestService::class)->canFulfill($user, $request);
    }

    public function close(User $user, AssetRequest $request): bool
    {
        return app(AssetRequestService::class)->canClose($user, $request);
    }
}
