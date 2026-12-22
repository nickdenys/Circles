import { router } from '@inertiajs/react';
import axios, { AxiosError } from 'axios';
import { Check, Loader2, Pencil, Trash2 } from 'lucide-react';
import { FormEvent, ReactNode, useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';

import { Button } from '@/components/kit/Button';
import { CardModal } from '@/components/kit/CardModal';
import { CoverMosaic } from '@/components/kit/CoverArt';
import { Label } from '@/components/kit/Label';
import { useIsMobile } from '@/hooks/use-is-mobile';
import CropListImageDialog from './CropListImageDialog';
import ConfirmSlugOverrideDialog, { type SlugHistoryConflict } from './ConfirmSlugOverrideDialog';
import { DialogField } from './DialogField';

interface EditListDialogProps {
    listId: number;
    title: string;
    description: string | null;
    imageUrl: string | null;
    covers: (string | null)[];
    showScores: boolean;
    autoAddReleaseYear: number | null;
    currentYear: number;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}

/** An on/off switch in the style of the app's settings rows. */
function Switch({ id, checked, onChange }: { id: string; checked: boolean; onChange: (checked: boolean) => void }) {
    return (
        <button
            id={id}
            type="button"
            role="switch"
            aria-checked={checked}
            aria-labelledby={`${id}-title`}
            aria-describedby={`${id}-description`}
            onClick={() => onChange(!checked)}
            style={{
                position: 'relative',
                width: 40,
                height: 24,
                flex: 'none',
                padding: 0,
                border: 'none',
                borderRadius: 999,
                background: checked ? 'var(--accent)' : 'var(--line-strong)',
                cursor: 'pointer',
                transition: 'background var(--dur-fast) var(--ease-out)',
            }}
        >
            <span
                style={{
                    position: 'absolute',
                    top: 3,
                    left: checked ? 19 : 3,
                    width: 18,
                    height: 18,
                    borderRadius: '50%',
                    background: '#fff',
                    boxShadow: '0 1px 2px rgba(0,0,0,0.25)',
                    transition: 'left var(--dur-fast) var(--ease-out)',
                }}
            />
        </button>
    );
}

/**
 * The list's cover as a button, Spotify style: shows the photo, or the album
 * covers when there is none, and reveals "Choose photo" on hover or focus.
 */
function ImageTile({
    image,
    covers,
    onClick,
}: {
    image: string | null;
    covers: (string | null)[];
    onClick: () => void;
}) {
    const [active, setActive] = useState(false);
    return (
        <button
            type="button"
            id="edit-image-button"
            aria-label={image ? 'Change photo' : 'Choose photo'}
            onClick={onClick}
            onMouseEnter={() => setActive(true)}
            onMouseLeave={() => setActive(false)}
            onFocus={() => setActive(true)}
            onBlur={() => setActive(false)}
            style={{
                position: 'relative',
                padding: 0,
                border: 'none',
                background: 'none',
                borderRadius: 14,
                cursor: 'pointer',
                flex: 'none',
            }}
        >
            <CoverMosaic covers={covers} image={image} size={180} gap={3} radius={14} inner={4} />
            <span
                aria-hidden="true"
                style={{
                    position: 'absolute',
                    inset: 0,
                    display: 'flex',
                    flexDirection: 'column',
                    alignItems: 'center',
                    justifyContent: 'center',
                    gap: 8,
                    borderRadius: 14,
                    background: 'rgba(20, 16, 12, 0.6)',
                    color: '#fff',
                    fontSize: 14,
                    fontWeight: 600,
                    opacity: active ? 1 : 0,
                    transition: 'opacity var(--dur-fast) var(--ease-out)',
                }}
            >
                <Pencil size={28} strokeWidth={2} />
                Choose photo
            </span>
        </button>
    );
}

function OptionRow({
    id,
    title,
    description,
    checked,
    onChange,
    children,
}: {
    id: string;
    title: string;
    description: string;
    checked: boolean;
    onChange: (checked: boolean) => void;
    children?: ReactNode;
}) {
    return (
        <div style={{ padding: '14px 0', borderBottom: '1px solid var(--line)' }}>
            <div style={{ display: 'flex', alignItems: 'flex-start', gap: 16 }}>
                <label htmlFor={id} style={{ flex: 1, cursor: 'pointer' }}>
                    <span
                        id={`${id}-title`}
                        style={{ display: 'block', fontSize: 15, fontWeight: 600, color: 'var(--fg1)' }}
                    >
                        {title}
                    </span>
                    <span
                        id={`${id}-description`}
                        style={{
                            display: 'block',
                            marginTop: 3,
                            fontSize: 13.5,
                            lineHeight: 1.5,
                            color: 'var(--fg2)',
                        }}
                    >
                        {description}
                    </span>
                </label>
                <Switch id={id} checked={checked} onChange={onChange} />
            </div>
            {checked && children && <div style={{ marginTop: 12 }}>{children}</div>}
        </div>
    );
}

export default function EditListDialog({
    listId,
    title: initialTitle,
    description: initialDescription,
    imageUrl: initialImageUrl,
    covers,
    showScores: initialShowScores,
    autoAddReleaseYear: initialAutoAddReleaseYear,
    currentYear,
    open,
    onOpenChange,
}: EditListDialogProps) {
    const isMobile = useIsMobile();
    const [title, setTitle] = useState(initialTitle);
    const [description, setDescription] = useState(initialDescription ?? '');
    const [showScores, setShowScores] = useState(initialShowScores);
    const [autoAdd, setAutoAdd] = useState(initialAutoAddReleaseYear !== null);
    const [autoAddYear, setAutoAddYear] = useState(String(initialAutoAddReleaseYear ?? currentYear));
    const yearOptions = Array.from({ length: 17 }, (_, offset) => currentYear + 1 - offset);
    if (initialAutoAddReleaseYear !== null && !yearOptions.includes(initialAutoAddReleaseYear)) {
        yearOptions.push(initialAutoAddReleaseYear);
        yearOptions.sort((a, b) => b - a);
    }
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [conflict, setConflict] = useState<SlugHistoryConflict | null>(null);
    const [newImage, setNewImage] = useState<File | null>(null);
    const [newImagePreview, setNewImagePreview] = useState<string | null>(null);
    const [imageRemoved, setImageRemoved] = useState(false);
    const [imageToCrop, setImageToCrop] = useState<File | null>(null);
    const imageInputRef = useRef<HTMLInputElement>(null);
    const shownImage = newImagePreview ?? (imageRemoved ? null : initialImageUrl);

    useEffect(() => {
        if (!newImage) {
            setNewImagePreview(null);
            return;
        }
        const url = URL.createObjectURL(newImage);
        setNewImagePreview(url);
        return () => URL.revokeObjectURL(url);
    }, [newImage]);

    useEffect(() => {
        if (open) {
            setTitle(initialTitle);
            setDescription(initialDescription ?? '');
            setShowScores(initialShowScores);
            setAutoAdd(initialAutoAddReleaseYear !== null);
            setAutoAddYear(String(initialAutoAddReleaseYear ?? currentYear));
            setNewImage(null);
            setImageRemoved(false);
            setImageToCrop(null);
            setErrors({});
            setConflict(null);
        }
    }, [open, initialTitle, initialDescription, initialShowScores, initialAutoAddReleaseYear, currentYear]);

    function submit(force: boolean) {
        setProcessing(true);
        setErrors({});

        axios
            .put(`/lists/${listId}`, {
                title,
                description,
                show_scores: showScores,
                auto_add_release_year: autoAdd ? Number(autoAddYear) : null,
                force_slug: force,
            })
            .then(saveImage)
            .then(() => {
                toast.success('List updated.');
                onOpenChange(false);
                router.reload();
            })
            .catch((error: AxiosError<Record<string, unknown>>) => {
                const data = error.response?.data;
                if (data && data.error === 'slug_history_conflict') {
                    setConflict({
                        conflicting_slug: data.conflicting_slug as string,
                        previous_owner_title: data.previous_owner_title as string,
                        suggested_alternative: data.suggested_alternative as string,
                    });
                    return;
                }
                const fieldErrors = (data?.errors ?? {}) as Record<string, string[]>;
                const mapped: Record<string, string> = {};
                Object.entries(fieldErrors).forEach(([k, v]) => {
                    mapped[k] = Array.isArray(v) ? v[0] : String(v);
                });
                setErrors(mapped);

                if (Object.keys(mapped).length === 0) {
                    toast.error('Could not save this list. Please try again.');
                }
            })
            .finally(() => setProcessing(false));
    }

    /**
     * Uploads the newly cropped image, or removes the current one, once the
     * rest of the list has saved. Leaves the image alone when it was not touched.
     */
    function saveImage(): Promise<unknown> {
        if (newImage) {
            const form = new FormData();
            form.append('image', newImage);
            return axios.post(`/lists/${listId}/image`, form);
        }
        if (imageRemoved && initialImageUrl) {
            return axios.delete(`/lists/${listId}/image`);
        }
        return Promise.resolve();
    }

    function handleImageChosen(file: File | undefined) {
        if (imageInputRef.current) imageInputRef.current.value = '';
        if (file) setImageToCrop(file);
    }

    function handleImageCropped(image: File) {
        setImageToCrop(null);
        setNewImage(image);
        setImageRemoved(false);
    }

    function handleImageRemove() {
        setNewImage(null);
        setImageRemoved(true);
    }

    function handleSubmit(e: FormEvent) {
        e.preventDefault();
        submit(false);
    }

    function handleOpenChange(value: boolean) {
        if (!value) {
            setErrors({});
            setConflict(null);
        }
        onOpenChange(value);
    }

    return (
        <>
            {open && (
                <CardModal
                    label="EDIT LIST"
                    ariaLabel="Edit list"
                    width={600}
                    onClose={() => {
                        if (conflict || imageToCrop) {
                            return;
                        }
                        handleOpenChange(false);
                    }}
                    footer={
                        <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 10 }}>
                            <Button
                                variant="ghost"
                                type="button"
                                onClick={() => handleOpenChange(false)}
                                disabled={processing}
                            >
                                Cancel
                            </Button>
                            <Button
                                variant="primary"
                                type="submit"
                                form="edit-list-form"
                                icon={processing ? undefined : Check}
                                disabled={processing}
                            >
                                {processing && <Loader2 size={15} strokeWidth={2} className="animate-spin" />}
                                Save
                            </Button>
                        </div>
                    }
                >
                    <form
                        id="edit-list-form"
                        onSubmit={handleSubmit}
                        style={{ display: 'flex', flexDirection: 'column', gap: 20 }}
                    >
                        <div style={{ display: 'flex', flexWrap: 'wrap', gap: 20, alignItems: 'flex-start' }}>
                            <div
                                style={{
                                    display: 'flex',
                                    flexDirection: 'column',
                                    alignItems: 'center',
                                    gap: 6,
                                    flex: isMobile ? '1 1 100%' : 'none',
                                }}
                            >
                                <ImageTile
                                    image={shownImage}
                                    covers={covers}
                                    onClick={() => imageInputRef.current?.click()}
                                />
                                <input
                                    ref={imageInputRef}
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp,image/gif"
                                    hidden
                                    id="edit-image-input"
                                    onChange={(event) => handleImageChosen(event.target.files?.[0])}
                                />
                                {shownImage && (
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        type="button"
                                        icon={Trash2}
                                        onClick={handleImageRemove}
                                        id="edit-image-remove"
                                    >
                                        Remove photo
                                    </Button>
                                )}
                                {errors.image && (
                                    <p
                                        style={{
                                            margin: 0,
                                            maxWidth: 180,
                                            fontSize: 12.5,
                                            textAlign: 'center',
                                            color: 'var(--critical)',
                                        }}
                                    >
                                        {errors.image}
                                    </p>
                                )}
                            </div>
                            <div
                                style={{
                                    flex: 1,
                                    minWidth: 220,
                                    display: 'flex',
                                    flexDirection: 'column',
                                    gap: 20,
                                }}
                            >
                                <DialogField
                                    id="edit-title"
                                    label="Title"
                                    value={title}
                                    onChange={setTitle}
                                    error={errors.title}
                                    autoFocus
                                />
                                <DialogField
                                    id="edit-description"
                                    label="Description"
                                    value={description}
                                    onChange={setDescription}
                                    error={errors.description}
                                    optional
                                    multiline
                                />
                            </div>
                        </div>
                        <div style={{ borderTop: '1px solid var(--line)', paddingTop: 18 }}>
                            <Label style={{ display: 'block', marginBottom: 4 }}>List options</Label>
                            <OptionRow
                                id="edit-show-scores"
                                title="Show scores"
                                description="Show your score next to each album. On the share link, your written reviews show too."
                                checked={showScores}
                                onChange={setShowScores}
                            />
                            <OptionRow
                                id="edit-auto-add"
                                title="Auto-add reviewed albums"
                                description="Albums you review from the chosen year join the bottom of this list. Removing a review takes them off again."
                                checked={autoAdd}
                                onChange={setAutoAdd}
                            >
                                <div
                                    style={{
                                        display: 'flex',
                                        alignItems: 'center',
                                        gap: 10,
                                        flexWrap: 'wrap',
                                        fontSize: 14,
                                        color: 'var(--fg1)',
                                    }}
                                >
                                    <label htmlFor="edit-auto-add-year">Albums released in</label>
                                    <select
                                        id="edit-auto-add-year"
                                        value={autoAddYear}
                                        onChange={(event) => setAutoAddYear(event.target.value)}
                                        aria-invalid={!!errors.auto_add_release_year || undefined}
                                        style={{
                                            padding: '7px 30px 7px 12px',
                                            borderRadius: 8,
                                            border: `1.5px solid ${errors.auto_add_release_year ? 'var(--critical)' : 'var(--line-strong)'}`,
                                            background: 'var(--surface-2)',
                                            color: 'var(--fg1)',
                                            fontFamily: 'var(--font-sans)',
                                            fontSize: 14,
                                            fontWeight: 600,
                                            cursor: 'pointer',
                                        }}
                                    >
                                        {yearOptions.map((year) => (
                                            <option key={year} value={String(year)}>
                                                {year}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                {errors.auto_add_release_year && (
                                    <p style={{ margin: '7px 0 0', fontSize: 12.5, color: 'var(--critical)' }}>
                                        {errors.auto_add_release_year}
                                    </p>
                                )}
                            </OptionRow>
                        </div>
                    </form>
                </CardModal>
            )}

            {imageToCrop && (
                <CropListImageDialog
                    file={imageToCrop}
                    onCancel={() => setImageToCrop(null)}
                    onConfirm={handleImageCropped}
                />
            )}

            <ConfirmSlugOverrideDialog
                open={conflict !== null}
                conflict={conflict}
                onUseAnyway={() => {
                    setConflict(null);
                    submit(true);
                }}
                onCancel={() => setConflict(null)}
            />
        </>
    );
}
