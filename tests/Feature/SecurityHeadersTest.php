<?php

test('every response tells browsers not to frame the app or guess content types', function (string $url) {
    $this->get($url)
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Security-Policy');
})->with(['/login', '/', '/does-not-exist', '/api/user', '/robots.txt']);

test('scripts run only with the nonce of their own response', function () {
    $nonces = [];

    foreach (range(1, 2) as $visit) {
        $response = $this->get('/login')->assertSuccessful();

        preg_match("/script-src 'self' 'nonce-([^']+)'/", $response->headers->get('Content-Security-Policy'), $policy);
        preg_match_all('/<script(?![^>]*application\/ld\+json)[^>]*>/', $response->getContent(), $scripts);

        expect($scripts[0])->not->toBeEmpty()
            ->each->toContain('nonce="'.$policy[1].'"');

        $nonces[] = $policy[1];
    }

    expect($nonces[0])->not->toBe($nonces[1]);
});

test('only https responses require https from then on', function () {
    $this->get('http://localhost/login')->assertHeaderMissing('Strict-Transport-Security');
    $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
});
