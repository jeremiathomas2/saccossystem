<?php

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * Member notifications are not yet modelled in the backend; return an
     * empty feed so the client renders its empty state correctly.
     */
    public function index(Request $request): array
    {
        return ['data' => [], 'meta' => ['unread' => 0]];
    }
}
