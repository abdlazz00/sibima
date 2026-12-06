<?php

namespace App\Http\Requests;

use App\Models\ApprovalRequest;
use App\Services\ApprovalWorkflowService;
use Illuminate\Foundation\Http\FormRequest;

class CancelApprovalRequest extends FormRequest
{
    public function authorize(): bool
    {
        $approvalRequest = $this->route('approvalRequest');

        return $approvalRequest instanceof ApprovalRequest
            && app(ApprovalWorkflowService::class)->canCancel($this->user(), $approvalRequest);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['note' => ['required', 'string', 'max:1000']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['note.required' => 'Alasan pembatalan wajib diisi.'];
    }
}
