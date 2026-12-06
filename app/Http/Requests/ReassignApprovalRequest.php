<?php

namespace App\Http\Requests;

use App\Models\ApprovalRequest;
use App\Services\ApprovalWorkflowService;
use Illuminate\Foundation\Http\FormRequest;

class ReassignApprovalRequest extends FormRequest
{
    public function authorize(): bool
    {
        $approvalRequest = $this->route('approvalRequest');

        return $approvalRequest instanceof ApprovalRequest
            && app(ApprovalWorkflowService::class)->canReassign($this->user(), $approvalRequest);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'note' => ['required', 'string', 'max:1000'],
            'step_order' => ['required', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'user_id.required' => 'Pilih user tujuan pengalihan.',
            'note.required' => 'Alasan pengalihan wajib diisi.',
        ];
    }
}
