<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Support\ChatReport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ChatReportController extends Controller
{
    private const PERIODS = [7, 30, 90, 365];

    public function __invoke(Request $request, ChatReport $report): Response
    {
        $days = in_array($request->integer('days'), self::PERIODS, true) ? $request->integer('days') : 30;

        return Inertia::render('admin/chats/Report', ['days' => $days, 'periods' => self::PERIODS, 'report' => $report->of($days)]);
    }
}
