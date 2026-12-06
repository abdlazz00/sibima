import { Button } from '@/Components/ui/base/buttons/button';
import { Tooltip } from '@/Components/ui/base/tooltip/tooltip';
import { RecordNavigation as RecordNavigationData } from '@/types';
import { ChevronLeft, ChevronRight } from '@untitledui/icons';

interface RecordNavigationProps {
    navigation?: RecordNavigationData | null;
}

export default function RecordNavigation({ navigation }: RecordNavigationProps) {
    if (!navigation || navigation.total < 1) {
        return null;
    }

    return (
        <nav aria-label="Navigasi antar data" className="inline-flex shrink-0 items-center gap-1.5 print:hidden">
            {navigation.prev ? (
                <Tooltip title="Sebelumnya" description={navigation.prev.label} placement="bottom" arrow delay={250}>
                    <Button
                        color="secondary"
                        size="xs"
                        iconLeading={ChevronLeft}
                        href={navigation.prev.url}
                        aria-label={`Sebelumnya: ${navigation.prev.label}`}
                    >
                        <span className="hidden sm:inline">Sebelumnya</span>
                    </Button>
                </Tooltip>
            ) : (
                <Button
                    color="secondary"
                    size="xs"
                    iconLeading={ChevronLeft}
                    isDisabled
                    aria-label="Tidak ada data sebelumnya"
                >
                    <span className="hidden sm:inline">Sebelumnya</span>
                </Button>
            )}

            <span
                className="min-w-[3.25rem] text-center text-xs font-medium tabular-nums text-slate-500"
                aria-live="polite"
            >
                {navigation.position} / {navigation.total}
            </span>

            {navigation.next ? (
                <Tooltip title="Selanjutnya" description={navigation.next.label} placement="bottom" arrow delay={250}>
                    <Button
                        color="secondary"
                        size="xs"
                        iconTrailing={ChevronRight}
                        href={navigation.next.url}
                        aria-label={`Selanjutnya: ${navigation.next.label}`}
                    >
                        <span className="hidden sm:inline">Selanjutnya</span>
                    </Button>
                </Tooltip>
            ) : (
                <Button
                    color="secondary"
                    size="xs"
                    iconTrailing={ChevronRight}
                    isDisabled
                    aria-label="Tidak ada data selanjutnya"
                >
                    <span className="hidden sm:inline">Selanjutnya</span>
                </Button>
            )}
        </nav>
    );
}
