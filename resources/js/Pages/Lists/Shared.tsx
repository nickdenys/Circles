/**
 * Public, read-only view of a shared list. Reached through /shared/{hash} by
 * anyone holding the link, with or without an account. Everything that changes
 * data lives on Lists/Show and is deliberately absent here.
 */
import { Head, InfiniteScroll } from '@inertiajs/react';
import { CheckCircle, Clock, Loader2, Music, Play, StickyNote } from 'lucide-react';
import { CSSProperties, ReactNode, useState } from 'react';
import { AlbumGenres } from '@/components/kit/AlbumGenres';
import { CoverMosaic, MiniCover } from '@/components/kit/CoverArt';
import { IconButton } from '@/components/kit/IconButton';
import { Label } from '@/components/kit/Label';
import { Score } from '@/components/kit/Score';
import { StatBlock } from '@/components/kit/StatBlock';
import { listColor } from '@/components/kit/theme';
import { ViewModeToggle, type ViewMode } from '@/components/kit/ViewModeToggle';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { useIsMobile } from '@/hooks/use-is-mobile';
import PublicLayout from '@/Layouts/PublicLayout';

type ListType = 'system' | 'custom' | 'reviewed';

interface SharedList {
    id: number;
    title: string;
    description: string | null;
    type: ListType;
    showScores: boolean;
    /** The view the owner chose in the share dialog; null until they choose one. */
    viewMode: ViewMode | null;
    imageUrl: string | null;
    owner: { name: string; avatar: string | null };
    albumsCount: number;
    totalTracks: number;
    totalRuntimeMs: number;
}

interface SharedAlbum {
    id: number;
    title: string;
    artists: string;
    coverUrl: string | null;
    runtimeMs: number;
    totalTracks: number;
    releaseDate: string;
    spotifyUrl: string;
    genres: string[];
    note: string | null;
    rating: number | null;
    review: string | null;
}

interface SharedProps {
    list: SharedList;
    albums: { data: SharedAlbum[]; next_page_url: string | null };
    [key: string]: unknown;
}

/**
 * Column template shared by the header and its rows. The dense list view swaps the
 * large cover for a thumbnail and gives the artist and genres their own columns.
 */
function tableColumns(dense: boolean): string {
    return dense
        ? '26px 32px minmax(0, 1.2fr) minmax(0, 0.8fr) var(--genres-column) 40px 130px 50px'
        : '26px 76px 1fr 40px 200px 50px';
}

/** A visitor's own pick for this list wins over the owner's default, if their browser lets us keep one. */
function initialViewMode(list: SharedList): ViewMode {
    try {
        const stored = window.localStorage.getItem(`shared-list-${list.id}-view`);
        if (stored === 'grid' || stored === 'list' || stored === 'table') return stored;
    } catch {
        /* ignore */
    }
    return list.viewMode ?? 'table';
}

function formatRuntime(ms: number): string {
    const totalMinutes = Math.round(ms / 60000);
    if (totalMinutes >= 60) {
        const hours = Math.floor(totalMinutes / 60);
        const minutes = totalMinutes % 60;
        return `${hours}h ${String(minutes).padStart(2, '0')}m`;
    }
    return `${totalMinutes} min`;
}

function formatRuntimeShort(ms: number): string {
    const totalMinutes = Math.round(ms / 60000);
    if (totalMinutes >= 60) {
        const hours = Math.floor(totalMinutes / 60);
        const minutes = totalMinutes % 60;
        return `${hours}h${String(minutes).padStart(2, '0')}`;
    }
    return `${totalMinutes}m`;
}

function formatRuntimeStat(ms: number): { value: string; unit: string } | null {
    if (ms <= 0) {
        return null;
    }
    const minutes = ms / 60000;
    if (minutes <= 120) {
        return { value: String(Math.round(minutes)), unit: 'min' };
    }
    const hours = minutes / 60;
    if (hours > 20) {
        return { value: String(Math.round(hours)), unit: 'hours' };
    }
    const rounded = Math.round(hours * 10) / 10;
    return { value: Number.isInteger(rounded) ? String(rounded) : rounded.toFixed(1), unit: 'hours' };
}

function AlbumCover({ album, size }: { album: SharedAlbum; size: number | string }) {
    if (album.coverUrl) {
        return <MiniCover src={album.coverUrl} alt={album.title} size={size} radius={0} />;
    }
    return (
        <div
            style={{
                width: size,
                height: size,
                background: 'var(--surface-2)',
                display: 'flex',
                alignItems: 'center',
                justifyContent: 'center',
                color: 'var(--fg3)',
            }}
        >
            <Music size={typeof size === 'number' ? Math.round(size * 0.36) : 48} strokeWidth={2} />
        </div>
    );
}

function PlayLink({ album }: { album: SharedAlbum }) {
    const [hover, setHover] = useState(false);

    return (
        <a
            href={album.spotifyUrl}
            target="_blank"
            rel="noopener noreferrer"
            title="Open in Spotify"
            aria-label={`Open ${album.title} in Spotify`}
            onMouseEnter={() => setHover(true)}
            onMouseLeave={() => setHover(false)}
            style={{
                width: 30,
                height: 30,
                borderRadius: 8,
                flex: 'none',
                display: 'inline-flex',
                alignItems: 'center',
                justifyContent: 'center',
                border: '1px solid ' + (hover ? 'var(--line-ink)' : 'var(--line-strong)'),
                background: hover ? 'var(--surface-3)' : 'transparent',
                color: hover ? 'var(--fg1)' : 'var(--fg2)',
                transition: 'all var(--dur-fast) var(--ease-out)',
                textDecoration: 'none',
            }}
        >
            <Play size={14} strokeWidth={2} style={{ marginLeft: 1 }} />
        </a>
    );
}

function AlbumText({ label, text, indent }: { label: string; text: string | null; indent: number }) {
    if (!text?.trim()) {
        return null;
    }

    return (
        <div style={{ padding: `0 16px 13px ${indent}px` }}>
            <div style={{ display: 'flex', flexDirection: 'column', gap: 7, maxWidth: 620 }}>
                <Label accent>{label}</Label>
                <p
                    className="album-review"
                    style={{
                        margin: 0,
                        fontSize: 13.5,
                        lineHeight: 1.55,
                        color: 'var(--fg2)',
                        whiteSpace: 'pre-wrap',
                    }}
                >
                    {text}
                </p>
            </div>
        </div>
    );
}

/** Who made the list. The initial stands in for a missing picture or one Spotify no longer serves. */
function ListOwner({ owner }: { owner: SharedList['owner'] }) {
    const [avatarFailed, setAvatarFailed] = useState(false);
    const size = 28;

    return (
        <div style={{ display: 'flex', alignItems: 'center', gap: 9, minWidth: 0 }}>
            {owner.avatar && !avatarFailed ? (
                <img
                    src={owner.avatar}
                    alt=""
                    onError={() => setAvatarFailed(true)}
                    style={{ width: size, height: size, borderRadius: '50%', flex: 'none', objectFit: 'cover' }}
                />
            ) : (
                <span
                    aria-hidden="true"
                    style={{
                        width: size,
                        height: size,
                        borderRadius: '50%',
                        background: 'color-mix(in srgb, var(--line-strong) 45%, transparent)',
                        display: 'inline-flex',
                        alignItems: 'center',
                        justifyContent: 'center',
                        color: 'var(--fg1)',
                        fontFamily: 'var(--font-display)',
                        fontWeight: 700,
                        fontSize: 13,
                        flex: 'none',
                    }}
                >
                    {owner.name.charAt(0).toUpperCase()}
                </span>
            )}
            <span
                style={{
                    fontSize: 14.5,
                    color: 'var(--fg2)',
                    minWidth: 0,
                    whiteSpace: 'nowrap',
                    overflow: 'hidden',
                    textOverflow: 'ellipsis',
                }}
            >
                Made by <span style={{ fontWeight: 600, color: 'var(--fg1)' }}>{owner.name}</span>
            </span>
        </div>
    );
}

/** Opens the review and note where a view has no room to print them. */
function AlbumTextButton({ album }: { album: SharedAlbum }) {
    const texts = [
        { label: 'Review', text: album.review },
        { label: 'Note', text: album.note },
    ].filter(({ text }) => text?.trim());

    if (texts.length === 0) {
        return null;
    }

    const name = texts.map(({ label }) => label.toLowerCase()).join(' and ');

    return (
        <Popover>
            <PopoverTrigger
                render={
                    <IconButton
                        icon={StickyNote}
                        label={`Read the ${name} of ${album.title}`}
                        size={15}
                        boxSize={32}
                        style={{ color: 'var(--accent)', margin: '-9px -4px' }}
                    />
                }
            />
            <PopoverContent
                aria-label={`${album.title}: ${name}`}
                style={{
                    width: 'min(340px, calc(100vw - 32px))',
                    maxHeight: 'min(320px, var(--available-height))',
                    overflowY: 'auto',
                    overscrollBehavior: 'contain',
                    padding: 16,
                    display: 'flex',
                    flexDirection: 'column',
                    gap: 14,
                    background: 'var(--surface)',
                    borderColor: 'var(--line-strong)',
                    borderRadius: 12,
                    boxShadow: 'var(--shadow-md)',
                }}
            >
                {texts.map(({ label, text }) => (
                    <div key={label} style={{ display: 'flex', flexDirection: 'column', gap: 7 }}>
                        <Label accent>{label}</Label>
                        <p
                            style={{
                                margin: 0,
                                fontSize: 13.5,
                                lineHeight: 1.55,
                                color: 'var(--fg2)',
                                whiteSpace: 'pre-wrap',
                                overflowWrap: 'anywhere',
                            }}
                        >
                            {text}
                        </p>
                    </div>
                ))}
            </PopoverContent>
        </Popover>
    );
}

/** The whole cover opens Spotify, so it works by tap as well as by hover. */
function SharedAlbumCard({ album, index }: { album: SharedAlbum; index: number }) {
    const [hover, setHover] = useState(false);
    const isMobile = useIsMobile();
    const releaseYear = album.releaseDate ? album.releaseDate.slice(0, 4) : '';
    const badge: CSSProperties = {
        position: 'absolute',
        top: 8,
        fontFamily: 'var(--font-mono)',
        pointerEvents: 'none',
    };

    return (
        <div
            data-album-db-id={album.id}
            onMouseEnter={() => setHover(true)}
            onMouseLeave={() => setHover(false)}
            style={{
                display: 'flex',
                flexDirection: 'column',
                gap: 11,
                minWidth: 0,
                transition: 'transform var(--dur-fast) var(--ease-out)',
                transform: hover ? 'translateY(-4px)' : 'none',
            }}
        >
            <a
                href={album.spotifyUrl}
                target="_blank"
                rel="noopener noreferrer"
                title="Open in Spotify"
                aria-label={`Open ${album.title} in Spotify${album.rating != null ? `, rated ${album.rating.toFixed(1)}` : ''}`}
                style={{
                    position: 'relative',
                    display: 'block',
                    borderRadius: 10,
                    overflow: 'hidden',
                    border: '1px solid var(--line)',
                    boxShadow: hover ? 'var(--shadow-md)' : 'var(--shadow-sm)',
                    transition: 'box-shadow var(--dur-fast) var(--ease-out)',
                    aspectRatio: '1 / 1',
                }}
            >
                <AlbumCover album={album} size="100%" />
                <span
                    style={{
                        ...badge,
                        left: 8,
                        background: 'rgba(14,12,9,0.62)',
                        color: '#fff',
                        fontSize: 10,
                        letterSpacing: '0.1em',
                        padding: '3px 6px',
                        borderRadius: 6,
                        backdropFilter: 'blur(2px)',
                    }}
                >
                    {String(index + 1).padStart(2, '0')}
                </span>
                {album.rating != null && (
                    <span
                        style={{
                            ...badge,
                            right: 8,
                            background: 'var(--fg1)',
                            color: 'var(--bg)',
                            fontWeight: 700,
                            fontSize: 12,
                            padding: '3px 7px',
                            borderRadius: 7,
                        }}
                    >
                        {album.rating.toFixed(1)}
                    </span>
                )}
                {!isMobile && (
                    <span
                        style={{
                            position: 'absolute',
                            inset: 0,
                            background: 'linear-gradient(transparent 45%, rgba(0,0,0,0.5))',
                            opacity: hover ? 1 : 0,
                            transition: 'opacity var(--dur-fast)',
                            display: 'flex',
                            alignItems: 'flex-end',
                            justifyContent: 'flex-end',
                            padding: 11,
                        }}
                    >
                        <span
                            style={{
                                width: 38,
                                height: 38,
                                borderRadius: '50%',
                                background: 'var(--accent)',
                                color: 'var(--accent-on)',
                                display: 'inline-flex',
                                alignItems: 'center',
                                justifyContent: 'center',
                                boxShadow: 'var(--shadow-md)',
                            }}
                        >
                            <Play size={17} strokeWidth={2} style={{ marginLeft: 1 }} />
                        </span>
                    </span>
                )}
            </a>

            <div style={{ display: 'flex', flexDirection: 'column', gap: 3, minWidth: 0 }}>
                <div style={{ display: 'flex', alignItems: 'center', gap: 6, minWidth: 0 }}>
                    <span
                        style={{
                            fontSize: 14.5,
                            fontWeight: 600,
                            lineHeight: 1.25,
                            whiteSpace: 'nowrap',
                            overflow: 'hidden',
                            textOverflow: 'ellipsis',
                        }}
                    >
                        {album.title}
                    </span>
                    <AlbumTextButton album={album} />
                </div>
                <div
                    style={{
                        fontSize: 13,
                        color: 'var(--fg2)',
                        whiteSpace: 'nowrap',
                        overflow: 'hidden',
                        textOverflow: 'ellipsis',
                    }}
                >
                    {album.artists}
                </div>
                {releaseYear && <Label style={{ fontSize: 10, marginTop: 1 }}>{releaseYear}</Label>}
                {album.genres.length > 0 && <AlbumGenres genres={album.genres} style={{ marginTop: 5 }} />}
            </div>
        </div>
    );
}

function SharedAlbumRow({
    album,
    index,
    metric,
    dense,
}: {
    album: SharedAlbum;
    index: number;
    metric: 'runtime' | 'rating';
    dense: boolean;
}) {
    const [hover, setHover] = useState(false);
    const isMobile = useIsMobile();
    const releaseYear = album.releaseDate ? album.releaseDate.slice(0, 4) : '';
    const coverSize = isMobile ? (dense ? 40 : 54) : dense ? 32 : 76;

    if (isMobile) {
        return (
            <div data-album-db-id={album.id} style={{ borderBottom: '1px solid var(--line)' }}>
                <div
                    style={{
                        display: 'flex',
                        alignItems: 'center',
                        gap: 12,
                        padding: dense ? '6px 2px' : '10px 2px',
                        minHeight: dense ? 52 : 72,
                    }}
                >
                    <Label style={{ fontSize: 10, width: 18, flex: 'none' }}>
                        {String(index + 1).padStart(2, '0')}
                    </Label>
                    <div
                        style={{
                            width: coverSize,
                            height: coverSize,
                            flex: 'none',
                            borderRadius: dense ? 6 : 8,
                            overflow: 'hidden',
                            border: '1px solid var(--line)',
                        }}
                    >
                        <AlbumCover album={album} size={coverSize} />
                    </div>
                    <div style={{ flex: 1, minWidth: 0 }}>
                        <div
                            style={{
                                fontSize: dense ? 14.5 : 15.5,
                                fontWeight: 600,
                                letterSpacing: '-0.01em',
                                whiteSpace: 'nowrap',
                                overflow: 'hidden',
                                textOverflow: 'ellipsis',
                            }}
                        >
                            {album.title}
                        </div>
                        <div
                            style={{
                                fontSize: 13,
                                color: 'var(--fg2)',
                                marginTop: 1,
                                whiteSpace: 'nowrap',
                                overflow: 'hidden',
                                textOverflow: 'ellipsis',
                            }}
                        >
                            {album.artists}
                        </div>
                        {!dense && (
                            <Label style={{ fontSize: 10, display: 'block', marginTop: 3 }}>
                                {releaseYear && `${releaseYear} · `}
                                {album.totalTracks} TRK
                                {metric === 'runtime' &&
                                    ` · ${album.runtimeMs > 0 ? formatRuntimeShort(album.runtimeMs) : '—'}`}
                            </Label>
                        )}
                    </div>
                    {metric === 'rating' && (
                        <div style={{ flex: 'none' }}>
                            <Score value={album.rating} />
                        </div>
                    )}
                    <div style={{ flex: 'none' }}>
                        <PlayLink album={album} />
                    </div>
                </div>

                {album.genres.length > 0 && (
                    <AlbumGenres
                        genres={album.genres}
                        wrap={!dense}
                        style={{ margin: dense ? '-1px 2px 9px 84px' : '-3px 2px 12px 98px' }}
                    />
                )}
                <AlbumText label="Review" text={album.review} indent={dense ? 84 : 98} />
                <AlbumText label="Note" text={album.note} indent={dense ? 84 : 98} />
            </div>
        );
    }

    return (
        <div
            data-album-db-id={album.id}
            onMouseEnter={() => setHover(true)}
            onMouseLeave={() => setHover(false)}
            style={{
                borderRadius: 10,
                background: hover ? 'var(--surface-3)' : 'transparent',
                transition: 'background var(--dur-fast)',
            }}
        >
            <div
                style={{
                    display: 'grid',
                    gridTemplateColumns: tableColumns(dense),
                    alignItems: 'center',
                    gap: 14,
                    padding: dense ? '4px 12px' : '10px 12px',
                }}
            >
                <Label style={{ textAlign: 'right' }}>{String(index + 1).padStart(2, '0')}</Label>
                <div
                    style={{
                        width: coverSize,
                        height: coverSize,
                        borderRadius: dense ? 5 : 9,
                        overflow: 'hidden',
                        border: '1px solid var(--line)',
                        boxShadow: hover ? 'var(--shadow-sm)' : 'none',
                        transition: 'box-shadow var(--dur-fast)',
                    }}
                >
                    <AlbumCover album={album} size={coverSize} />
                </div>
                {dense ? (
                    <>
                        <div style={{ minWidth: 0, display: 'flex', alignItems: 'center', gap: 6 }}>
                            <span
                                style={{
                                    fontSize: 14.5,
                                    fontWeight: 600,
                                    letterSpacing: '-0.01em',
                                    whiteSpace: 'nowrap',
                                    overflow: 'hidden',
                                    textOverflow: 'ellipsis',
                                }}
                            >
                                {album.title}
                            </span>
                            <AlbumTextButton album={album} />
                        </div>
                        <div
                            style={{
                                fontSize: 13.5,
                                color: 'var(--fg2)',
                                whiteSpace: 'nowrap',
                                overflow: 'hidden',
                                textOverflow: 'ellipsis',
                            }}
                        >
                            {album.artists}
                        </div>
                        <div className="genres-col" style={{ minWidth: 0 }}>
                            <AlbumGenres genres={album.genres} />
                        </div>
                    </>
                ) : (
                    <div style={{ minWidth: 0 }}>
                        <div
                            style={{
                                fontSize: 17,
                                fontWeight: 600,
                                letterSpacing: '-0.01em',
                                whiteSpace: 'nowrap',
                                overflow: 'hidden',
                                textOverflow: 'ellipsis',
                            }}
                        >
                            {album.title}
                        </div>
                        <div
                            style={{
                                fontSize: 13.5,
                                color: 'var(--fg2)',
                                marginTop: 1,
                                whiteSpace: 'nowrap',
                                overflow: 'hidden',
                                textOverflow: 'ellipsis',
                            }}
                        >
                            {album.artists}
                        </div>
                        {album.genres.length > 0 && <AlbumGenres genres={album.genres} style={{ marginTop: 7 }} />}
                    </div>
                )}
                <div style={{ display: 'flex', justifyContent: 'flex-end' }}>
                    <PlayLink album={album} />
                </div>
                <Label
                    className="meta-col"
                    style={{
                        textAlign: 'right',
                        whiteSpace: 'nowrap',
                        fontVariantNumeric: 'tabular-nums',
                    }}
                >
                    <span style={{ display: 'inline-block', minWidth: '4ch', textAlign: 'right' }}>
                        {releaseYear}
                    </span>
                    {' · '}
                    <span style={{ display: 'inline-block', minWidth: '3ch', textAlign: 'right' }}>
                        {album.totalTracks}
                    </span>
                    {' TRK'}
                </Label>
                {metric === 'rating' ? (
                    <span style={{ textAlign: 'right' }}>
                        <Score value={album.rating} />
                    </span>
                ) : (
                    <Label style={{ textAlign: 'right', whiteSpace: 'nowrap', color: 'var(--fg2)' }}>
                        {album.runtimeMs > 0 ? formatRuntime(album.runtimeMs) : '—'}
                    </Label>
                )}
            </div>

            {!dense && <AlbumText label="Review" text={album.review} indent={142} />}
            {!dense && <AlbumText label="Note" text={album.note} indent={142} />}
        </div>
    );
}

export default function Shared({ list, albums }: SharedProps) {
    const isMobile = useIsMobile();
    const [viewMode, setViewMode] = useState<ViewMode>(() => initialViewMode(list));
    const isGrid = viewMode === 'grid';
    const isDense = viewMode === 'list';
    const metric: 'runtime' | 'rating' = list.showScores ? 'rating' : 'runtime';
    const runtimeStat = formatRuntimeStat(list.totalRuntimeMs);
    const hasAlbums = albums.data.length > 0;
    const TypeIcon = list.type === 'reviewed' ? CheckCircle : list.type === 'system' ? Clock : null;

    function changeViewMode(mode: ViewMode) {
        setViewMode(mode);
        try {
            window.localStorage.setItem(`shared-list-${list.id}-view`, mode);
        } catch {
            /* ignore */
        }
    }

    return (
        <>
            <Head title={list.title} />

            <div
                style={{
                    maxWidth: 1140,
                    margin: '0 auto',
                    padding: isMobile
                        ? '0 16px calc(64px + env(safe-area-inset-bottom))'
                        : '0 40px 96px',
                }}
            >
                <div
                    style={
                        isMobile
                            ? {
                                  display: 'flex',
                                  flexDirection: 'column-reverse',
                                  alignItems: 'flex-start',
                                  gap: 20,
                                  padding: '20px 0 18px',
                              }
                            : {
                                  display: 'flex',
                                  justifyContent: 'space-between',
                                  alignItems: 'flex-start',
                                  gap: 48,
                                  padding: '26px 0 22px',
                                  flexWrap: 'wrap',
                              }
                    }
                >
                    <div
                        style={{
                            display: 'flex',
                            flexDirection: 'column',
                            gap: isMobile ? 12 : 14,
                            flex: 1,
                            minWidth: isMobile ? 0 : 320,
                            maxWidth: 620,
                            width: isMobile ? '100%' : undefined,
                        }}
                    >
                        <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
                            {TypeIcon ? (
                                <TypeIcon size={18} strokeWidth={2} style={{ color: 'var(--accent)' }} />
                            ) : (
                                <span
                                    style={{
                                        width: 13,
                                        height: 13,
                                        borderRadius: '50%',
                                        background: listColor(list.id),
                                        boxShadow: `0 0 0 4px ${listColor(list.id)}22`,
                                    }}
                                />
                            )}
                            <Label ink>SHARED LIST</Label>
                        </div>
                        <h1
                            style={{
                                fontFamily: 'var(--font-display)',
                                fontWeight: 800,
                                fontSize: isMobile ? 'clamp(32px, 10vw, 42px)' : 54,
                                lineHeight: isMobile ? 1.02 : 0.98,
                                letterSpacing: '-0.03em',
                                margin: 0,
                                color: 'var(--fg1)',
                                textWrap: 'balance',
                            }}
                        >
                            {list.title}
                        </h1>
                        {list.description && (
                            <p
                                style={{
                                    fontSize: isMobile ? 15.5 : 17,
                                    margin: 0,
                                    maxWidth: 540,
                                    color: 'var(--fg2)',
                                    lineHeight: 1.55,
                                    whiteSpace: 'pre-line',
                                }}
                            >
                                {list.description}
                            </p>
                        )}
                        <ListOwner owner={list.owner} />
                    </div>

                    <CoverMosaic
                        covers={albums.data.slice(0, 4).map((album) => album.coverUrl)}
                        image={list.imageUrl}
                        size={isMobile ? 132 : 208}
                        gap={3}
                        radius={14}
                        inner={4}
                        hard
                    />
                </div>

                <div
                    style={{
                        display: 'flex',
                        gap: isMobile ? 32 : 48,
                        alignItems: 'center',
                        padding: isMobile ? '14px 0' : '16px 0',
                        borderTop: '1px solid var(--line)',
                        borderBottom: '1px solid var(--line)',
                        flexWrap: 'wrap',
                    }}
                >
                    <StatBlock value={list.albumsCount} caption="Albums filed" size={isMobile ? 22 : 26} />
                    {list.totalTracks > 0 && (
                        <StatBlock value={list.totalTracks} caption="Total tracks" size={isMobile ? 22 : 26} />
                    )}
                    {runtimeStat && (
                        <StatBlock
                            value={runtimeStat.value}
                            unit={runtimeStat.unit}
                            caption="Total runtime"
                            size={isMobile ? 22 : 26}
                        />
                    )}
                </div>

                {!hasAlbums ? (
                    <div
                        style={{
                            textAlign: 'center',
                            padding: isMobile ? '56px 0' : '96px 0',
                            color: 'var(--fg3)',
                        }}
                    >
                        <Music
                            size={42}
                            strokeWidth={2}
                            style={{ color: 'var(--line-strong)', margin: '0 auto 16px' }}
                        />
                        <div
                            style={{
                                fontFamily: 'var(--font-display)',
                                fontWeight: 700,
                                fontSize: isMobile ? 21 : 24,
                                color: 'var(--fg1)',
                                marginBottom: 6,
                            }}
                        >
                            Nothing filed here yet.
                        </div>
                        <Label>This list is empty for now.</Label>
                    </div>
                ) : (
                    <div style={{ marginTop: isMobile ? 16 : 22 }}>
                        <div style={{ display: 'flex', justifyContent: 'flex-end', marginBottom: 16 }}>
                            <ViewModeToggle viewMode={viewMode} onChange={changeViewMode} />
                        </div>
                        {!isMobile && !isGrid && (
                            <div
                                style={{
                                    display: 'grid',
                                    gridTemplateColumns: tableColumns(isDense),
                                    alignItems: 'center',
                                    gap: 14,
                                    padding: '0 12px 10px',
                                    borderBottom: '1px solid var(--line)',
                                    marginBottom: isDense ? 4 : 6,
                                }}
                            >
                                <Label style={{ textAlign: 'right' }}>#</Label>
                                <span />
                                <Label>Album</Label>
                                {isDense && <Label>Artist</Label>}
                                {isDense && <Label className="genres-col">Genres</Label>}
                                <span />
                                <Label className="meta-col" style={{ textAlign: 'right' }}>
                                    Year · Tracks
                                </Label>
                                <Label style={{ textAlign: 'right' }}>
                                    {metric === 'rating' ? 'Rating' : 'Runtime'}
                                </Label>
                            </div>
                        )}
                        <InfiniteScroll
                            data="albums"
                            style={
                                isGrid
                                    ? {
                                          display: 'grid',
                                          gridTemplateColumns: isMobile
                                              ? 'repeat(auto-fill, minmax(min(100%, 140px), 1fr))'
                                              : 'repeat(auto-fill, minmax(168px, 1fr))',
                                          gap: isMobile ? 14 : 26,
                                      }
                                    : {
                                          display: 'flex',
                                          flexDirection: 'column',
                                          gap: isMobile || isDense ? 0 : 2,
                                      }
                            }
                            loading={() => (
                                <div
                                    id="album-scroll-sentinel"
                                    style={{ display: 'flex', justifyContent: 'center', padding: 16, gridColumn: '1 / -1' }}
                                >
                                    <Loader2
                                        size={20}
                                        strokeWidth={2}
                                        className="animate-spin"
                                        style={{ color: 'var(--fg3)' }}
                                    />
                                </div>
                            )}
                        >
                            {albums.data.map((album, index) =>
                                isGrid ? (
                                    <SharedAlbumCard key={album.id} album={album} index={index} />
                                ) : (
                                    <SharedAlbumRow
                                        key={album.id}
                                        album={album}
                                        index={index}
                                        metric={metric}
                                        dense={isDense}
                                    />
                                ),
                            )}
                        </InfiniteScroll>
                    </div>
                )}
            </div>
        </>
    );
}

Shared.layout = (page: ReactNode) => <PublicLayout>{page}</PublicLayout>;
