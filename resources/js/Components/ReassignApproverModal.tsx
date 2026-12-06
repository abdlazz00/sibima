import { Dialog, Modal, ModalOverlay } from '@/Components/ui/application/modals/modal';
import { Button } from '@/Components/ui/base/buttons/button';
import { Select } from '@/Components/ui/base/select/select';
import { TextArea } from '@/Components/ui/base/textarea/textarea';
import { ReassignCandidate } from '@/types';
import { useForm } from '@inertiajs/react';

interface ReassignApproverModalProps {
    approvalRequestId: number;
    candidates: ReassignCandidate[];
    stepOrder: number;
    stepLabel?: string;
    onClose: () => void;
}

export default function ReassignApproverModal({ approvalRequestId, candidates, stepOrder, stepLabel, onClose }: ReassignApproverModalProps) {
    const form = useForm({
        user_id: '',
        note: '',
        step_order: stepOrder,
    });

    const handleClose = () => {
        if (form.processing) return;
        form.reset();
        form.clearErrors();
        onClose();
    };

    const submit = () => {
        if (form.processing || !form.data.user_id || !form.data.note.trim()) return;
        form.transform((data) => ({
            user_id: Number(data.user_id),
            note: data.note.trim(),
            step_order: stepOrder,
        }));
        form.post(route('approval-requests.reassign', approvalRequestId), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                form.clearErrors();
                onClose();
            },
        });
    };

    return (
        <ModalOverlay
            isOpen
            isDismissable={!form.processing}
            isKeyboardDismissDisabled={form.processing}
            onOpenChange={(open) => {
                if (!open) handleClose();
            }}
        >
            <Modal className="sm:max-w-md">
                <Dialog aria-labelledby="reassign-approver-title">
                    <div className="w-full space-y-4 p-6">
                        <div>
                            <h3 id="reassign-approver-title" className="mb-2 text-base font-bold text-slate-900">
                                Alihkan Approver
                            </h3>
                            <p className="text-xs leading-relaxed text-slate-600">
                                Langkah {stepOrder}
                                {stepLabel ? ` (${stepLabel})` : ''} yang sedang menunggu akan dialihkan ke satu user tertentu. Perubahan ini hanya berlaku untuk
                                pengajuan ini dan tercatat di riwayat.
                            </p>
                        </div>
                        {form.errors.step_order && (
                            <p role="alert" className="text-xs font-medium text-red-600">
                                {form.errors.step_order}
                            </p>
                        )}
                        <Select
                            label="Alihkan ke"
                            isRequired
                            placeholder="Pilih user..."
                            items={candidates.map((c) => ({ id: String(c.id), label: `${c.name} (${c.role ?? '-'}${c.unit ? `, ${c.unit}` : ''})` }))}
                            selectedKey={form.data.user_id || null}
                            onSelectionChange={(key) => form.setData('user_id', String(key))}
                            isInvalid={Boolean(form.errors.user_id)}
                            hint={form.errors.user_id}
                        >
                            {(item) => <Select.Item id={item.id} label={item.label} />}
                        </Select>
                        <TextArea
                            label="Alasan"
                            isRequired
                            rows={3}
                            maxLength={1000}
                            value={form.data.note}
                            onChange={(v) => form.setData('note', v)}
                            isInvalid={Boolean(form.errors.note)}
                            hint={form.errors.note}
                        />
                        <div className="flex items-center justify-end gap-3 pt-2">
                            <Button color="secondary" size="md" isDisabled={form.processing} onPress={handleClose}>
                                Batal
                            </Button>
                            <Button
                                color="primary"
                                size="md"
                                isLoading={form.processing}
                                isDisabled={!form.data.user_id || !form.data.note.trim()}
                                onPress={submit}
                            >
                                Alihkan
                            </Button>
                        </div>
                    </div>
                </Dialog>
            </Modal>
        </ModalOverlay>
    );
}
