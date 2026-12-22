import { LayoutGrid, List as ListIcon, Rows4 } from 'lucide-react';
import { useIsMobile } from '@/hooks/use-is-mobile';
import { IconButton } from './IconButton';
import { Label } from './Label';

export type ViewMode = 'grid' | 'table' | 'list';

interface ViewModeToggleProps {
    viewMode: ViewMode;
    onChange: (mode: ViewMode) => void;
    /** Ignores clicks while a save runs. The buttons stay focusable, so keyboard users keep their place. */
    locked?: boolean;
    /** Keeps the button ids unique when a page shows more than one toggle. */
    idPrefix?: string;
}

/** Switches a list's albums between the table, the dense list and the cover grid. */
export function ViewModeToggle({ viewMode, onChange, locked = false, idPrefix = '' }: ViewModeToggleProps) {
    const isMobile = useIsMobile();

    function pick(mode: ViewMode) {
        if (!locked) {
            onChange(mode);
        }
    }

    return (
        <div style={{ display: 'flex', gap: 10, alignItems: 'center', flex: 'none' }}>
            {!isMobile && (
                <Label style={{ fontSize: 10 }}>
                    {viewMode === 'grid' ? 'Grid' : viewMode === 'list' ? 'List' : 'Table'}
                </Label>
            )}
            <div
                style={{
                    display: 'flex',
                    gap: 4,
                    alignItems: 'center',
                    background: 'var(--surface-2)',
                    borderRadius: 10,
                    padding: 3,
                    opacity: locked ? 0.5 : 1,
                    transition: locked ? 'opacity var(--dur-fast) 200ms' : undefined,
                }}
            >
                <IconButton
                    icon={ListIcon}
                    label="Table"
                    size={18}
                    boxSize={isMobile ? 40 : 34}
                    active={viewMode === 'table'}
                    aria-pressed={viewMode === 'table'}
                    aria-disabled={locked}
                    onClick={() => pick('table')}
                    id={`${idPrefix}view-mode-list`}
                />
                <IconButton
                    icon={Rows4}
                    label="List"
                    size={18}
                    boxSize={isMobile ? 40 : 34}
                    active={viewMode === 'list'}
                    aria-pressed={viewMode === 'list'}
                    aria-disabled={locked}
                    onClick={() => pick('list')}
                    id={`${idPrefix}view-mode-dense`}
                />
                <IconButton
                    icon={LayoutGrid}
                    label="Grid"
                    size={18}
                    boxSize={isMobile ? 40 : 34}
                    active={viewMode === 'grid'}
                    aria-pressed={viewMode === 'grid'}
                    aria-disabled={locked}
                    onClick={() => pick('grid')}
                    id={`${idPrefix}view-mode-grid`}
                />
            </div>
        </div>
    );
}
