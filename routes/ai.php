<?php

use App\Http\Middleware\EnsureUserIsAllowlisted;
use App\Mcp\Servers\AlbumListServer;
use Laravel\Mcp\Facades\Mcp;

Mcp::web('/mcp', AlbumListServer::class)->middleware(['auth:sanctum', EnsureUserIsAllowlisted::class, 'throttle:60,1']);
