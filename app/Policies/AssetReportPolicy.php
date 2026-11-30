<?php

namespace App\Policies;

use App\Models\Asset;
use App\Models\AssetReport;
use App\Models\User;
use App\Services\ApprovalWorkflowService;

class AssetReportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('laporan-insiden.view');
    }

    public function view(User $user, AssetReport $report): bool
    {
        if ($user->can('laporan-insiden.view') && $user->canAccessUnit($report->unit)) {
            return true;
        }

        if ($report->created_by === $user->id && $user->can('laporan-insiden.create')) {
            return true;
        }

        return app(ApprovalWorkflowService::class)->canInspect($user, $report->approvalRequest);
    }

    public function create(User $user, ?Asset $asset = null): bool
    {
        if (! $user->can('laporan-insiden.create')) {
            return false;
        }

        if ($asset !== null) {
            return $user->canAccessUnit($asset->unit);
        }

        $unitIds = $user->accessibleUnitIds();

        return $unitIds === null || $unitIds !== [];
    }
}
