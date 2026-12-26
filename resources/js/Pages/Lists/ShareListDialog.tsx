import { router } from '@inertiajs/react';
import axios from 'axios';
import { Check, Copy, Globe, Link2, Loader2, Lock, RefreshCw } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';

import { Button } from '@/components/kit/Button';
import { CardModal } from '@/components/kit/CardModal';
import { Label } from '@/components/kit/Label';
import { ViewModeToggle, type ViewMode } from '@/components/kit/ViewModeToggle';

interface ShareListDialogProps {
    listId: number;
    isShared: boolean;
    shareUrl: string | null;
    defaultView: ViewMode;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}

export default function ShareListDialog({
    listId,
    isShared,
    shareUrl,
    defaultView,
    open,
    onOpenChange,
}: ShareListDialogProps) {
    const [processing, setProcessing] = useState(false);
    const [copied, setCopied] = useState(false);
    const [savingView, setSavingView] = useState(false);
    const [confirmingReplace, setConfirmingReplace] = useState(false);
    /* One request at a time: a share response carries the list's props and would undo a view still being saved. */
    const busy = processing || savingView;
    const copyTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

    useEffect(() => {
        if (open) {
            setCopied(false);
            setConfirmingReplace(false);
        }
    }, [open]);

    useEffect(() => () => {
        if (copyTimer.current) {
            clearTimeout(copyTimer.current);
        }
    }, []);

    /* The dialog stays open across these visits so the link appears in place. */
    const visitOptions = {
        preserveScroll: true,
        preserveState: true,
        onStart: () => setProcessing(true),
        onFinish: () => setProcessing(false),
    };

    function toggleSharing() {
        setConfirmingReplace(false);

        if (isShared) {
            router.delete(`/lists/${listId}/share`, visitOptions);
            return;
        }

        router.post(`/lists/${listId}/share`, {}, visitOptions);
    }

    function replaceLink() {
        router.put(`/lists/${listId}/share`, {}, {
            ...visitOptions,
            onSuccess: () => {
                setConfirmingReplace(false);
                setCopied(false);
                toast.success('New link created. The old one no longer works.');
            },
        });
    }

    function changeDefaultView(mode: ViewMode) {
        const previous = defaultView;

        setSavingView(true);
        router.replaceProp('list.viewMode', mode);
        axios
            .patch(`/lists/${listId}/view`, { view_mode: mode }, { timeout: 10000 })
            .catch(() => {
                /* The owner may have left, or come back and picked again, before this failed. */
                router.replaceProp('list', (list: { id: number; viewMode: ViewMode | null } | undefined) =>
                    list?.id === listId && list.viewMode === mode ? { ...list, viewMode: previous } : list,
                );
                toast.error('Could not save the default view. Please try again.');
            })
            .finally(() => setSavingView(false));
    }

    function copyLink() {
        if (!shareUrl) {
            return;
        }

        navigator.clipboard.writeText(shareUrl).then(() => {
            setCopied(true);
            if (copyTimer.current) {
                clearTimeout(copyTimer.current);
            }
            copyTimer.current = setTimeout(() => setCopied(false), 2000);
        });
    }

    if (!open) {
        return null;
    }

    return (
        <CardModal
            label="SHARE LIST"
            ariaLabel="Share list"
            width={520}
            onClose={() => onOpenChange(false)}
            footer={
                <div style={{ display: 'flex', justifyContent: 'space-between', gap: 10 }}>
                    <Button
                        variant={isShared ? 'ghost' : 'primary'}
                        type="button"
                        icon={processing ? undefined : isShared ? Lock : Globe}
                        onClick={toggleSharing}
                        disabled={busy}
                        id="toggle-sharing-button"
                    >
                        {processing && <Loader2 size={15} strokeWidth={2} className="animate-spin" />}
                        {isShared ? 'Stop sharing' : 'Create share link'}
                    </Button>
                    <Button variant="secondary" type="button" onClick={() => onOpenChange(false)}>
                        Done
                    </Button>
                </div>
            }
        >
            <div style={{ display: 'flex', flexDirection: 'column', gap: 18 }}>
                <p style={{ margin: 0, fontSize: 14.5, lineHeight: 1.6, color: 'var(--fg2)' }}>
                    {isShared
                        ? 'Anyone with this link can see this list, its albums, any notes, scores or reviews on them, and your name and profile picture. They see nothing else in your library, and they do not need an account.'
                        : 'Create a link that shows this list, its albums, any notes, scores or reviews on them, and your name and profile picture to anyone who opens it. No account needed, and nothing else in your library is reachable from it.'}
                </p>

                {isShared && shareUrl && (
                    <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
                        <Label accent>Share link</Label>
                        <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
                            <input
                                id="share-link-input"
                                readOnly
                                value={shareUrl}
                                onFocus={(event) => event.currentTarget.select()}
                                style={{
                                    flex: 1,
                                    minWidth: 0,
                                    fontFamily: 'var(--font-mono)',
                                    fontSize: 12.5,
                                    padding: '11px 12px',
                                    borderRadius: 10,
                                    border: '1px solid var(--line-strong)',
                                    background: 'var(--surface-2)',
                                    color: 'var(--fg1)',
                                }}
                            />
                            <Button
                                variant="secondary"
                                type="button"
                                icon={copied ? Check : Copy}
                                onClick={copyLink}
                                id="copy-share-link-button"
                            >
                                {copied ? 'Copied' : 'Copy'}
                            </Button>
                        </div>
                        {confirmingReplace ? (
                            <div
                                role="group"
                                aria-label="Replace link"
                                style={{ display: 'flex', flexWrap: 'wrap', alignItems: 'center', gap: 8 }}
                            >
                                <span style={{ flex: '1 1 200px', fontSize: 13.5, lineHeight: 1.5, color: 'var(--fg2)' }}>
                                    The current link will stop working for everyone who has it.
                                </span>
                                {/* Cancel takes the place of the first button, so a double click changes nothing. */}
                                <div style={{ display: 'flex', gap: 8, marginLeft: 'auto' }}>
                                    <Button
                                        variant="danger"
                                        size="sm"
                                        type="button"
                                        onClick={replaceLink}
                                        disabled={busy}
                                        id="confirm-replace-link-button"
                                    >
                                        Replace link
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        type="button"
                                        onClick={() => setConfirmingReplace(false)}
                                        disabled={busy}
                                        autoFocus
                                    >
                                        Cancel
                                    </Button>
                                </div>
                            </div>
                        ) : (
                            <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 8 }}>
                                <Label style={{ display: 'flex', alignItems: 'center', gap: 6 }}>
                                    <Link2 size={12} strokeWidth={2} />
                                    Works until you replace it
                                </Label>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    type="button"
                                    icon={RefreshCw}
                                    onClick={() => setConfirmingReplace(true)}
                                    disabled={busy}
                                    id="replace-link-button"
                                >
                                    Replace link
                                </Button>
                            </div>
                        )}
                    </div>
                )}

                <div
                    role="group"
                    aria-label="Default view"
                    aria-describedby="share-default-view-hint"
                    style={{
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'space-between',
                        gap: 16,
                        borderTop: '1px solid var(--line)',
                        paddingTop: 18,
                    }}
                >
                    <div style={{ minWidth: 0 }}>
                        <div style={{ fontSize: 15, fontWeight: 600, color: 'var(--fg1)' }}>Default view</div>
                        <div
                            id="share-default-view-hint"
                            style={{ fontSize: 13.5, lineHeight: 1.5, color: 'var(--fg2)', marginTop: 2 }}
                        >
                            How the list opens for visitors. They can still switch.
                        </div>
                    </div>
                    <ViewModeToggle
                        viewMode={defaultView}
                        onChange={changeDefaultView}
                        locked={busy}
                        idPrefix="share-"
                    />
                </div>
            </div>
        </CardModal>
    );
}
