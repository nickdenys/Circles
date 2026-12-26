<?php

namespace App\Http\Middleware;

use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = fn (): ?User => $request->user()?->isAllowlisted() ? $request->user() : null;

        return [
            ...parent::share($request),
            'appName' => config('app.name'),
            'auth' => fn () => $user()
                ? [
                    'user' => $user()->only('id', 'name', 'avatar'),
                ]
                : null,
            'currentRouteName' => $request->route()?->getName(),
            'sidebarLists' => fn () => $user()
                ? $user()
                    ->albumLists()
                    ->withCount('albums')
                    ->orderByRaw("CASE WHEN type IN ('system', 'reviewed') THEN 0 ELSE 1 END")
                    ->orderBy('title')
                    ->get(['id', 'title', 'slug', 'type'])
                    ->map(fn ($list) => [
                        'id' => $list->id,
                        'title' => $list->title,
                        'slug' => $list->slug,
                        'type' => $list->type,
                        'albumsCount' => $list->albums_count ?? 0,
                        'url' => route('lists.show', ['listSlug' => $list->slug]),
                    ])
                    ->all()
                : [],
            'flash' => [
                'token' => fn () => $request->session()->get('token'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
