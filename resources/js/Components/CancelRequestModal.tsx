import { Dialog, Modal, ModalOverlay } from '@/Components/ui/application/modals/modal';
import { Button } from '@/Components/ui/base/buttons/button';
import { TextArea } from '@/Components/ui/base/textarea/textarea';
import { useForm } from '@inertiajs/react';

interface CancelRequestModalProps {
    approvalRequestId: number;
    onClose: () => void;
    description: string;
}

export default function CancelRequestModal({ approvalRequestId, onClose, description }: CancelRequestModalProps) {
    const form = useForm({ note: '' });

    const handleClose = () => {
        if (form.processing) return;
        form.reset();
        form.clearErrors();
        onClose();
    };

    const cancel = () => {
        if (form.processing || !form.data.note.trim()) return;
        form.transform((data) => ({ note: data.note.trim() }));
        form.post(route('approval-requests.cancel', approvalRequestId), {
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
                <Dialog aria-labelledby="cancel-request-title">
                    <div className="w-full p-6">
                        <h3 id="cancel-request-title" className="mb-2 text-base font-bold text-slate-900">
                            Batalkan Pengajuan
                        </h3>
                        <p className="mb-4 text-xs leading-relaxed text-slate-600">{description}</p>
                        <TextArea
                            label="Alasan Pembatalan"
                            isRequired
                            rows={4}
                            maxLength={1000}
                            value={form.data.note}
                            onChange={(v) => form.setData('note', v)}
                            isInvalid={Boolean(form.errors.note)}
                            hint={form.errors.note}
                        />
                        <div className="mt-6 flex items-center justify-end gap-3">
                            <Button color="secondary" size="md" isDisabled={form.processing} onPress={handleClose}>
                                Kembali
                            </Button>
                            <Button color="primary-destructive" size="md" isLoading={form.processing} isDisabled={!form.data.note.trim()} onPress={cancel}>
                                Ya, Batalkan
                            </Button>
                        </div>
                    </div>
                </Dialog>
            </Modal>
        </ModalOverlay>
    );
}
