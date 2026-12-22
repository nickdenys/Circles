import { CSSProperties } from 'react';

/**
 * The album's genres as small tags. On a single line, tags that do not fit are left out
 * whole instead of being cut off; the full list shows on hover.
 */
export function AlbumGenres({ genres, wrap = false, style }: { genres: string[]; wrap?: boolean; style?: CSSProperties }) {
    return (
        <div
            className="album-genres"
            title={genres.join(', ') || undefined}
            style={{
                display: 'flex',
                flexWrap: 'wrap',
                gap: 4,
                maxHeight: wrap ? undefined : 17,
                overflow: 'hidden',
                ...style,
            }}
        >
            {genres.map((genre) => (
                <span
                    key={genre}
                    style={{
                        maxWidth: '100%',
                        height: 17,
                        padding: '0 6px',
                        borderRadius: 4,
                        background: 'color-mix(in srgb, var(--line-strong) 45%, transparent)',
                        color: 'var(--fg2)',
                        fontSize: 10.5,
                        fontWeight: 500,
                        lineHeight: '17px',
                        whiteSpace: 'nowrap',
                        overflow: 'hidden',
                        textOverflow: 'ellipsis',
                    }}
                >
                    {genre}
                </span>
            ))}
        </div>
    );
}
