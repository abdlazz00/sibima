<?php

namespace App\Http\Requests;

use App\Models\ApprovalRequest;
use App\Services\ApprovalWorkflowService;
use Illuminate\Foundation\Http\FormRequest;

class RejectApprovalRequest extends FormRequest
{
    public function authorize(): bool
    {
        $approvalRequest = $this->route('approvalRequest');

        return $approvalRequest instanceof ApprovalRequest
            && app(ApprovalWorkflowService::class)->canAct($this->user(), $approvalRequest);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['note' => ['required', 'string', 'max:1000']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['note.required' => 'Alasan penolakan wajib diisi.'];
    }
}
