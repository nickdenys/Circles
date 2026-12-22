<?php

test('the list detail page reflows its hero for mobile', function () {
    $content = file_get_contents(resource_path('js/Pages/Lists/Show.tsx'));

    expect($content)
        ->toContain('useIsMobile')
        ->toContain("flexDirection: 'column-reverse'")
        ->toContain("isMobile ? 'clamp(32px, 10vw, 42px)' : 54")
        ->toContain('size={isMobile ? 132 : 208}')
        ->toContain("'0 16px calc(64px + env(safe-area-inset-bottom))'");
});

test('the list detail stat band tightens on mobile', function () {
    $content = file_get_contents(resource_path('js/Pages/Lists/Show.tsx'));

    expect($content)
        ->toContain('gap: isMobile ? 32 : 48')
        ->toContain("padding: isMobile ? '14px 0' : '16px 0'")
        ->toContain('size={isMobile ? 22 : 26}');
});

test('the list detail toolbar scrolls horizontally and grows its view toggle on mobile', function () {
    $content = file_get_contents(resource_path('js/Pages/Lists/Show.tsx'));

    expect($content)
        ->toContain("className={isMobile ? 'hscroll' : undefined}")
        ->toContain("overflowX: isMobile ? 'auto' : 'visible'");

    expect(file_get_contents(resource_path('js/components/kit/ViewModeToggle.tsx')))
        ->toContain('boxSize={isMobile ? 40 : 34}');
});

test('the album table renders a compact single row on mobile', function () {
    $content = file_get_contents(resource_path('js/Pages/Lists/Show.tsx'));

    expect($content)
        ->toContain('/* Mobile: one compact row, no hover-only affordances, note indented below. */')
        ->toContain('const coverSize = isMobile ? (dense ? 40 : 54) : dense ? 32 : 76;')
        ->toContain('<AlbumCover album={album} size={coverSize} radius={0} />')
        ->toContain('boxSize={44}')
        ->toContain("padding: dense ? '0 2px 8px 70px' : '0 2px 12px 84px'")
        ->toContain("gap: isMobile || viewMode === 'list' ? 0 : 2");
});

test('the list view renders thin one-line rows next to the table and grid views', function () {
    $content = file_get_contents(resource_path('js/Pages/Lists/Show.tsx'));

    expect($content)
        ->toContain("return stored === 'grid' || stored === 'list' ? stored : 'table';")
        ->toContain("gridTemplateColumns: tableColumns(viewMode === 'list')")
        ->toContain("{viewMode === 'list' && <Label>Artist</Label>}")
        ->toContain("dense={viewMode === 'list'}")
        ->toContain('className="album-note-indicator"')
        ->toContain('{hasNote && !dense && (');

    expect(file_get_contents(resource_path('js/components/kit/ViewModeToggle.tsx')))
        ->toContain("type ViewMode = 'grid' | 'table' | 'list';")
        ->toContain('id="view-mode-dense"');
});

test('the desktop table header and meta column are dropped on mobile', function () {
    $content = file_get_contents(resource_path('js/Pages/Lists/Show.tsx'));

    expect($content)
        ->toContain('{!isMobile && (')
        ->toContain('className="meta-col"');

    expect(file_get_contents(resource_path('css/app.css')))
        ->toContain('.meta-col')
        ->toContain('display: none !important');
});

test('the album grid uses a denser mobile track', function () {
    $content = file_get_contents(resource_path('js/Pages/Lists/Show.tsx'));

    expect($content)
        ->toContain("'repeat(auto-fill, minmax(min(100%, 140px), 1fr))'")
        ->toContain('gap: isMobile ? 14 : 26');
});

test('manual reordering stays reachable on the mobile row', function () {
    $content = file_get_contents(resource_path('js/Pages/Lists/Show.tsx'));

    expect($content)
        ->toContain("display: draggable ? 'inline-flex' : 'none'")
        ->toContain("touchAction: 'none'");
});

test('card modal becomes a bottom sheet on mobile', function () {
    $content = file_get_contents(resource_path('js/components/kit/CardModal.tsx'));

    expect($content)
        ->toContain('useIsMobile')
        ->toContain("alignItems: isMobile ? 'flex-end' : 'center'")
        ->toContain("borderRadius: '16px 16px 0 0'")
        ->toContain("maxHeight: '92dvh'")
        ->toContain("animation: 'sheetIn var(--dur-base) var(--ease-out) both'")
        ->toContain('boxSize={isMobile ? 44 : 32}')
        ->toContain('env(safe-area-inset-bottom)');
});

test('the sheet animation and horizontal scroller utilities exist', function () {
    expect(file_get_contents(resource_path('css/app.css')))
        ->toContain('@keyframes sheetIn')
        ->toContain('.hscroll')
        ->toContain('scrollbar-width: none');
});

test('the mobile row shows the reviewed score with the desktop score style', function () {
    $content = file_get_contents(resource_path('js/Pages/Lists/Show.tsx'));

    expect($content)
        ->toContain("                    {metric === 'rating' && (\n                        <div style={{ flex: 'none' }}>\n                            <Score value={album.rating ?? null} />\n                        </div>\n                    )}")
        ->toContain("                                {metric === 'runtime' &&\n                                    ` · \${album.runtimeMs > 0 ? formatRuntimeShort(album.runtimeMs) : '—'}`}");
});
