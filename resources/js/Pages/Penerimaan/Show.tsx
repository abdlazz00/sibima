import ApprovalStepper from '@/Components/ApprovalStepper';
import ApprovalTimeline from '@/Components/ApprovalTimeline';
import CancelRequestModal from '@/Components/CancelRequestModal';
import ConfirmDialog from '@/Components/ConfirmDialog';
import PageHeader from '@/Components/PageHeader';
import ReassignApproverModal from '@/Components/ReassignApproverModal';
import RejectRequestModal from '@/Components/RejectRequestModal';
import { Badge } from '@/Components/ui/base/badges/badges';
import { Button } from '@/Components/ui/base/buttons/button';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { KONDISI_BADGE_COLOR, KONDISI_LABEL } from '@/lib/assetReport';
import { rupiah } from '@/lib/format';
import { PENERIMAAN_STATUS_COLOR, PENERIMAAN_STATUS_LABEL, penerimaanStatus } from '@/lib/penerimaanStatus';
import { BeritaAcaraPenerimaan, PageProps, ReassignCandidate, RecordNavigation } from '@/types';
import { Head, router } from '@inertiajs/react';
import { File05 } from '@untitledui/icons';
import { useState } from 'react';

interface ShowProps extends PageProps {
    beritaAcara: BeritaAcaraPenerimaan;
    can: { act: boolean; cancel: boolean; edit: boolean; delete: boolean; reassign: boolean };
    reassignCandidates: ReassignCandidate[];
    navigation: RecordNavigation;
}

export default function Show(props: ShowProps) {
    return <PenerimaanShowContent key={props.beritaAcara.id} {...props} />;
}

function PenerimaanShowContent({ beritaAcara, can, reassignCandidates, navigation }: ShowProps) {
    const [showReject, setShowReject] = useState(false);
    const [showCancel, setShowCancel] = useState(false);
    const [showReassign, setShowReassign] = useState(false);
    const [confirmingDelete, setConfirmingDelete] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const req = beritaAcara.approval_request;
    const steps = req?.steps ?? [];
    const total = (beritaAcara.items ?? []).reduce((sum, i) => sum + Number(i.nilai_per_unit) * i.jumlah_unit, 0);
    const status = penerimaanStatus(beritaAcara);

    const approve = () => {
        if (!req || submitting) return;
        setSubmitting(true);
        router.post(route('approval-requests.approve', req.id), {}, { preserveScroll: true, onFinish: () => setSubmitting(false) });
    };

    const deleteDraft = () => {
        setSubmitting(true);
        router.delete(route('penerimaan-aset.destroy', beritaAcara.id), {
            onFinish: () => {
                setSubmitting(false);
                setConfirmingDelete(false);
            },
        });
    };

    return (
        <AuthenticatedLayout>
            <Head title={`Penerimaan Aset #${beritaAcara.no_berita_acara}`} />

            <div className="space-y-6">
                <PageHeader
                    crumbs={[{ label: 'Penerimaan Aset', href: navigation.backUrl }, { label: 'Detail' }]}
                    title={`Penerimaan Aset #${beritaAcara.no_berita_acara}`}
                    navigation={navigation}
                    badges={
                        <Badge type="color" size="sm" color={PENERIMAAN_STATUS_COLOR[status]} className="rounded-sm">
                            {PENERIMAAN_STATUS_LABEL[status]}
                        </Badge>
                    }
                    actions={
                        <>
                            {can.delete && (
                                <Button color="primary-destructive" size="md" onPress={() => setConfirmingDelete(true)}>
                                    Hapus Draft
                                </Button>
                            )}
                            {can.edit && (
                                <Button color="primary-green" size="md" href={route('penerimaan-aset.edit', beritaAcara.id)}>
                                    Edit &amp; Ajukan
                                </Button>
                            )}
                            {can.cancel && (
                                <Button color="primary-destructive" size="md" onPress={() => setShowCancel(true)}>
                                    Batalkan Pengajuan
                                </Button>
                            )}
                            {can.reassign && (
                                <Button color="primary-violet" size="md" onPress={() => setShowReassign(true)}>
                                    Alihkan Approver
                                </Button>
                            )}
                            {can.act && (
                                <>
                                    <Button color="primary-destructive" size="md" isDisabled={submitting} onPress={() => setShowReject(true)}>
                                        Tolak
                                    </Button>
                                    <Button color="primary" size="md" isLoading={submitting} onPress={approve}>
                                        Setujui
                                    </Button>
                                </>
                            )}
                        </>
                    }
                />

                {!req && (
                    <div className="rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm text-slate-600">
                        Draft ini belum diajukan. Approver baru dapat melihatnya setelah Anda mengajukannya.
                    </div>
                )}

                {req && <ApprovalStepper request={req} />}

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
                        <p className="mb-3 text-base font-semibold text-slate-900">Detail Penerimaan</p>
                        <dl className="divide-y divide-slate-100 overflow-hidden rounded-lg border border-slate-200 text-sm">
                            {(
                                [
                                    ['No. Berita Acara', beritaAcara.no_berita_acara],
                                    ['Unit Kerja', beritaAcara.unit?.name ?? '—'],
                                    ['Tanggal Pengajuan', new Date(beritaAcara.tanggal_penerimaan).toLocaleDateString('id-ID')],
                                    ['Sumber Perolehan', beritaAcara.sumber_perolehan ?? '—'],
                                    ['No. Kontrak/SPK', beritaAcara.no_kontrak_spk],
                                    ['Vendor/Penyedia', beritaAcara.vendor ?? '—'],
                                    ['Total Nilai', rupiah(total)],
                                    ...(beritaAcara.catatan ? [['Catatan', beritaAcara.catatan]] : []),
                                ] as [string, string][]
                            ).map(([label, value], i) => (
                                <div key={label} className={`flex flex-col gap-1 px-3 py-2.5 sm:flex-row sm:gap-4 ${i % 2 === 0 ? 'bg-slate-50' : 'bg-white'}`}>
                                    <dt className="shrink-0 font-medium text-slate-500 sm:w-40">{label}</dt>
                                    <dd className="whitespace-pre-line text-slate-900">{value}</dd>
                                </div>
                            ))}
                        </dl>
                    </div>

                    <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
                        <p className="mb-3 text-base font-semibold text-slate-900">Rincian Barang Diterima</p>
                        <div className="space-y-3">
                            {beritaAcara.items?.map((item) => (
                                <div key={item.id} className="rounded-lg border border-slate-200 bg-slate-50 p-3">
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="min-w-0 space-y-1">
                                            <p className="text-sm font-semibold text-slate-900">{item.nama_aset}</p>
                                            {item.merk_type && <p className="text-xs text-slate-500">{item.merk_type}</p>}
                                            <div className="flex flex-wrap items-center gap-1.5 pt-0.5">
                                                {item.category?.name && (
                                                    <span className="rounded bg-white px-2 py-0.5 text-xs font-medium text-slate-600 ring-1 ring-slate-200">
                                                        {item.category.name}
                                                    </span>
                                                )}
                                                <Badge
                                                    type="color"
                                                    size="sm"
                                                    color={KONDISI_BADGE_COLOR[item.kondisi_awal] ?? 'gray'}
                                                    className="rounded-sm"
                                                >
                                                    {KONDISI_LABEL[item.kondisi_awal] ?? item.kondisi_awal}
                                                </Badge>
                                            </div>
                                        </div>
                                        <div className="shrink-0 text-right text-sm">
                                            <p className="font-semibold tabular-nums text-slate-900">{rupiah(Number(item.nilai_per_unit))} / unit</p>
                                            <p className="text-xs tabular-nums text-slate-500">{item.jumlah_unit} unit</p>
                                        </div>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>

                {(beritaAcara.photos?.length ?? 0) > 0 && (
                    <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
                        <p className="mb-3 text-base font-semibold text-slate-900">Dokumen Pendukung</p>
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {beritaAcara.photos?.map((doc, idx) => {
                                const fileUrl = doc.url ?? `/storage/${doc.path}`;
                                const isPdf = doc.path.toLowerCase().endsWith('.pdf');
                                const filename = doc.path.split('/').pop() ?? `Dokumen ${idx + 1}`;

                                return (
                                    <a
                                        key={doc.id}
                                        href={fileUrl}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="flex items-center gap-3 rounded-lg border border-slate-200 bg-slate-50 p-3 transition hover:border-blue-300 hover:bg-blue-50/40"
                                    >
                                        {isPdf ? (
                                            <div className="flex size-12 shrink-0 items-center justify-center rounded-md bg-red-50 text-red-600 ring-1 ring-red-200">
                                                <File05 className="size-6" aria-hidden="true" />
                                            </div>
                                        ) : (
                                            <img
                                                src={doc.thumbnail_url ?? fileUrl}
                                                alt={filename}
                                                className="size-12 shrink-0 rounded-md border border-slate-200 object-cover"
                                            />
                                        )}
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate text-sm font-medium text-slate-900">{filename}</p>
                                            <p className="text-xs text-blue-700">{isPdf ? 'Buka PDF' : 'Lihat Gambar'}</p>
                                        </div>
                                    </a>
                                );
                            })}
                        </div>
                    </div>
                )}

                {req && <ApprovalTimeline request={req} createdTitle="Pengajuan Dibuat" creatorName={beritaAcara.creator?.name} />}
            </div>

            {confirmingDelete && (
                <ConfirmDialog
                    title="Hapus Draft"
                    confirmLabel="Ya, Hapus Draft"
                    isLoading={submitting}
                    onConfirm={deleteDraft}
                    onClose={() => setConfirmingDelete(false)}
                >
                    Hapus draft ini?
                </ConfirmDialog>
            )}

            {showCancel && req && (
                <CancelRequestModal
                    approvalRequestId={req.id}
                    onClose={() => setShowCancel(false)}
                    description="Pengajuan akan dihentikan dan tidak lagi muncul di kotak persetujuan. Persetujuan yang sudah diberikan ikut hangus."
                />
            )}

            {showReassign && req && (
                <ReassignApproverModal
                    approvalRequestId={req.id}
                    candidates={reassignCandidates}
                    stepOrder={req.current_step}
                    stepLabel={steps.find((st) => st.step_order === req.current_step)?.label}
                    onClose={() => setShowReassign(false)}
                />
            )}

            {showReject && req && (
                <RejectRequestModal
                    approvalRequestId={req.id}
                    onClose={() => setShowReject(false)}
                    description="Tuliskan alasan penolakan secara jelas. Alasan ini akan terlihat oleh pengaju."
                />
            )}
        </AuthenticatedLayout>
    );
}
