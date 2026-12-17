import { Check, Loader2, ZoomIn, ZoomOut } from 'lucide-react';
import { KeyboardEvent, PointerEvent, useEffect, useLayoutEffect, useRef, useState } from 'react';
import { toast } from 'sonner';

import { Button } from '@/components/kit/Button';
import { CardModal } from '@/components/kit/CardModal';
import { Label } from '@/components/kit/Label';

const MAX_SQUARE = 300;
const MIN_SQUARE = 160;
const STAGE_MARGIN = 40;
const STAGE_SIDE_MARGIN = 16;
const MAX_ZOOM = 4;
const OUTPUT_SIZE = 1024;

interface CropListImageDialogProps {
    file: File;
    onCancel: () => void;
    onConfirm: (image: File) => void;
}

/**
 * The crop, held in image pixels: the point under the centre of the square and
 * the zoom. Keeping it independent of the on-screen square size lets the square
 * shrink on narrow screens, and lets every zoom step build on the latest one.
 */
interface Crop {
    zoom: number;
    centreX: number;
    centreY: number;
}

/**
 * Lets the owner pick the square part of a photo that becomes the list image:
 * drag to move, zoom with the slider, the wheel or the keyboard. The rest of
 * the photo stays visible, dimmed, around the square. Only the square is
 * uploaded, shrunk to at most OUTPUT_SIZE pixels.
 */
export default function CropListImageDialog({ file, onCancel, onConfirm }: CropListImageDialogProps) {
    const [image, setImage] = useState<HTMLImageElement | null>(null);
    const [crop, setCrop] = useState<Crop>({ zoom: 1, centreX: 0, centreY: 0 });
    const [square, setSquare] = useState(MAX_SQUARE);
    const [saving, setSaving] = useState(false);
    const [dragging, setDragging] = useState(false);
    const stageRef = useRef<HTMLDivElement>(null);
    const squareRef = useRef(square);
    const drag = useRef<{ pointerId: number; x: number; y: number } | null>(null);
    const onCancelRef = useRef(onCancel);

    useEffect(() => {
        onCancelRef.current = onCancel;
    }, [onCancel]);

    useEffect(() => {
        const url = URL.createObjectURL(file);
        const element = new Image();
        element.onload = () => {
            setImage(element);
            setCrop({ zoom: 1, centreX: element.naturalWidth / 2, centreY: element.naturalHeight / 2 });
        };
        element.onerror = () => {
            toast.error('The list image must be a JPG, PNG, WebP or GIF.');
            onCancelRef.current();
        };
        element.src = url;
        return () => URL.revokeObjectURL(url);
    }, [file]);

    useLayoutEffect(() => {
        const stage = stageRef.current;
        if (!stage) return;
        const measure = () => {
            const fitted = Math.min(MAX_SQUARE, Math.max(MIN_SQUARE, stage.clientWidth - STAGE_SIDE_MARGIN * 2));
            squareRef.current = fitted;
            setSquare(fitted);
        };
        measure();
        const observer = new ResizeObserver(measure);
        observer.observe(stage);
        return () => observer.disconnect();
    }, []);

    useEffect(() => {
        if (image) {
            stageRef.current?.focus();
        }
    }, [image]);

    /**
     * Keeps the square inside the image at the given zoom. Half the square,
     * in image pixels, is the short side over twice the zoom.
     */
    function clamp(next: Crop): Crop {
        if (!image) return next;
        const zoom = Math.min(MAX_ZOOM, Math.max(1, next.zoom));
        const half = Math.min(image.naturalWidth, image.naturalHeight) / (2 * zoom);
        return {
            zoom,
            centreX: Math.min(image.naturalWidth - half, Math.max(half, next.centreX)),
            centreY: Math.min(image.naturalHeight - half, Math.max(half, next.centreY)),
        };
    }

    function zoomBy(delta: number) {
        setCrop((current) => clamp({ ...current, zoom: current.zoom + delta }));
    }

    /** Moves the image by a distance in screen pixels. */
    function moveBy(dx: number, dy: number) {
        if (!image) return;
        setCrop((current) => {
            const pixelsPerImagePixel =
                (squareRef.current / Math.min(image.naturalWidth, image.naturalHeight)) * current.zoom;
            return clamp({
                ...current,
                centreX: current.centreX - dx / pixelsPerImagePixel,
                centreY: current.centreY - dy / pixelsPerImagePixel,
            });
        });
    }

    useEffect(() => {
        const stage = stageRef.current;
        if (!stage || !image) return;
        const handleWheel = (event: WheelEvent) => {
            event.preventDefault();
            zoomBy(-event.deltaY * 0.002);
        };
        stage.addEventListener('wheel', handleWheel, { passive: false });
        return () => stage.removeEventListener('wheel', handleWheel);
        // zoomBy only reads image, which this effect already depends on.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [image]);

    function handlePointerDown(event: PointerEvent<HTMLDivElement>) {
        event.currentTarget.setPointerCapture(event.pointerId);
        drag.current = { pointerId: event.pointerId, x: event.clientX, y: event.clientY };
        setDragging(true);
    }

    function handlePointerMove(event: PointerEvent<HTMLDivElement>) {
        const start = drag.current;
        if (!start || start.pointerId !== event.pointerId) return;
        drag.current = { ...start, x: event.clientX, y: event.clientY };
        moveBy(event.clientX - start.x, event.clientY - start.y);
    }

    function handlePointerUp(event: PointerEvent<HTMLDivElement>) {
        if (drag.current?.pointerId === event.pointerId) {
            drag.current = null;
            setDragging(false);
        }
    }

    function handleKeyDown(event: KeyboardEvent<HTMLDivElement>) {
        const step = event.shiftKey ? 40 : 10;
        const moves: Record<string, [number, number]> = {
            ArrowLeft: [step, 0],
            ArrowRight: [-step, 0],
            ArrowUp: [0, step],
            ArrowDown: [0, -step],
        };
        if (event.key === '+' || event.key === '=') {
            event.preventDefault();
            zoomBy(0.2);
            return;
        }
        if (event.key === '-') {
            event.preventDefault();
            zoomBy(-0.2);
            return;
        }
        const move = moves[event.key];
        if (!move) return;
        event.preventDefault();
        moveBy(move[0], move[1]);
    }

    async function handleSave() {
        if (!image) return;
        setSaving(true);
        try {
            const side = Math.min(image.naturalWidth, image.naturalHeight) / crop.zoom;
            onConfirm(await cropToFile(image, crop.centreX - side / 2, crop.centreY - side / 2, side));
        } catch {
            toast.error('Could not prepare this image. Please try another.');
            setSaving(false);
        }
    }

    const scale = image ? (square / Math.min(image.naturalWidth, image.naturalHeight)) * crop.zoom : 1;

    return (
        <CardModal
            label="LIST IMAGE"
            ariaLabel="Crop list image"
            width={540}
            closeButton={!saving}
            onClose={saving ? undefined : onCancel}
            footer={
                <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 10 }}>
                    <Button variant="ghost" type="button" onClick={onCancel} disabled={saving}>
                        Cancel
                    </Button>
                    <Button
                        variant="primary"
                        type="button"
                        icon={saving ? undefined : Check}
                        onClick={handleSave}
                        disabled={!image || saving}
                        id="crop-list-image-save"
                    >
                        {saving && <Loader2 size={15} strokeWidth={2} className="animate-spin" />}
                        Use image
                    </Button>
                </div>
            }
        >
            <div style={{ display: 'flex', flexDirection: 'column', alignItems: 'center', gap: 18 }}>
                <div
                    ref={stageRef}
                    id="crop-list-image-viewport"
                    role="group"
                    aria-roledescription="crop area"
                    aria-label="Part of the image to keep"
                    aria-describedby="crop-list-image-hint"
                    tabIndex={0}
                    onPointerDown={handlePointerDown}
                    onPointerMove={handlePointerMove}
                    onPointerUp={handlePointerUp}
                    onPointerCancel={handlePointerUp}
                    onKeyDown={handleKeyDown}
                    style={{
                        position: 'relative',
                        width: '100%',
                        height: square + STAGE_MARGIN * 2,
                        flex: 'none',
                        overflow: 'hidden',
                        borderRadius: 12,
                        background: 'var(--surface-2)',
                        cursor: dragging ? 'grabbing' : 'grab',
                        touchAction: 'none',
                        userSelect: 'none',
                    }}
                >
                    <div
                        style={{
                            position: 'absolute',
                            left: `calc(50% - ${square / 2}px)`,
                            top: STAGE_MARGIN,
                            width: square,
                            height: square,
                        }}
                    >
                        {image && (
                            <img
                                src={image.src}
                                alt=""
                                draggable={false}
                                style={{
                                    position: 'absolute',
                                    left: square / 2 - crop.centreX * scale,
                                    top: square / 2 - crop.centreY * scale,
                                    width: image.naturalWidth * scale,
                                    height: image.naturalHeight * scale,
                                    maxWidth: 'none',
                                    pointerEvents: 'none',
                                }}
                            />
                        )}
                        <span
                            aria-hidden="true"
                            style={{
                                position: 'absolute',
                                inset: 0,
                                borderRadius: 14,
                                border: '2px solid #fff',
                                boxShadow: '0 0 0 9999px rgba(20, 16, 12, 0.55)',
                                pointerEvents: 'none',
                            }}
                        />
                    </div>
                </div>

                <div style={{ display: 'flex', alignItems: 'center', gap: 10, width: square, maxWidth: '100%' }}>
                    <ZoomOut size={16} strokeWidth={2} style={{ color: 'var(--fg3)', flex: 'none' }} />
                    <input
                        type="range"
                        aria-label="Zoom"
                        min={1}
                        max={MAX_ZOOM}
                        step={0.01}
                        value={crop.zoom}
                        onChange={(event) => {
                            const zoom = Number(event.target.value);
                            setCrop((current) => clamp({ ...current, zoom }));
                        }}
                        disabled={!image}
                        style={{ flex: 1, minWidth: 0, accentColor: 'var(--accent)' }}
                    />
                    <ZoomIn size={16} strokeWidth={2} style={{ color: 'var(--fg3)', flex: 'none' }} />
                </div>
                <div id="crop-list-image-hint" style={{ textAlign: 'center' }}>
                    <Label>Drag or use arrow keys to move · + and − to zoom</Label>
                </div>
            </div>
        </CardModal>
    );
}

/**
 * Draws the chosen square of the image onto a canvas of at most OUTPUT_SIZE
 * pixels. WebP keeps transparency; browsers that cannot encode it get a JPEG
 * on white.
 */
async function cropToFile(image: HTMLImageElement, sx: number, sy: number, side: number): Promise<File> {
    const size = Math.max(1, Math.min(Math.round(side), OUTPUT_SIZE));
    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    const context = canvas.getContext('2d')!;
    context.imageSmoothingQuality = 'high';
    const draw = () => context.drawImage(image, sx, sy, side, side, 0, 0, size, size);
    const encode = (type: string) => new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, type, 0.9));

    draw();
    let blob = await encode('image/webp');
    if (blob?.type !== 'image/webp') {
        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, size, size);
        draw();
        blob = await encode('image/jpeg');
    }
    if (!blob) throw new Error('Could not encode the list image.');

    const extension = blob.type === 'image/webp' ? 'webp' : 'jpg';
    return new File([blob], `list-image.${extension}`, { type: blob.type });
}
