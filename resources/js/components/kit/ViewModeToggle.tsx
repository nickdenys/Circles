import { LayoutGrid, List as ListIcon, Rows4 } from 'lucide-react';
import { useIsMobile } from '@/hooks/use-is-mobile';
import { IconButton } from './IconButton';
import { Label } from './Label';

export type ViewMode = 'grid' | 'table' | 'list';

interface ViewModeToggleProps {
    viewMode: ViewMode;
    onChange: (mode: ViewMode) => void;
}

/** Switches a list's albums between the table, the dense list and the cover grid. */
export function ViewModeToggle({ viewMode, onChange }: ViewModeToggleProps) {
    const isMobile = useIsMobile();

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
                }}
            >
                <IconButton
                    icon={ListIcon}
                    label="Table"
                    size={18}
                    boxSize={isMobile ? 40 : 34}
                    active={viewMode === 'table'}
                    aria-pressed={viewMode === 'table'}
                    onClick={() => onChange('table')}
                    id="view-mode-list"
                />
                <IconButton
                    icon={Rows4}
                    label="List"
                    size={18}
                    boxSize={isMobile ? 40 : 34}
                    active={viewMode === 'list'}
                    aria-pressed={viewMode === 'list'}
                    onClick={() => onChange('list')}
                    id="view-mode-dense"
                />
                <IconButton
                    icon={LayoutGrid}
                    label="Grid"
                    size={18}
                    boxSize={isMobile ? 40 : 34}
                    active={viewMode === 'grid'}
                    aria-pressed={viewMode === 'grid'}
                    onClick={() => onChange('grid')}
                    id="view-mode-grid"
                />
            </div>
        </div>
    );
}
