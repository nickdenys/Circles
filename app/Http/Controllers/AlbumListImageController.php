<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAlbumListImageRequest;
use App\Models\AlbumList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AlbumListImageController extends Controller
{
    /**
     * Replace the list's cover with an uploaded image.
     */
    public function store(UpdateAlbumListImageRequest $request, AlbumList $albumList): RedirectResponse
    {
        $albumList->replaceImage($request->file('image'));

        return back();
    }

    /**
     * Drop the uploaded image so the list falls back to its album covers.
     */
    public function destroy(Request $request, AlbumList $albumList): RedirectResponse
    {
        abort_unless($albumList->user_id === $request->user()->id, 403);

        $albumList->replaceImage(null);

        return back();
    }
}
