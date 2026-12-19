<?php

namespace App\Http\Controllers;

use App\Enums\LabelType;
use App\Models\LabelPrintJob;
use App\Services\Labels\LabelRenderer;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * The printable HTML of a queued label, rendered from the job's stored fields for printers that take a browser page.
 */
class LabelPrintJobHtmlController extends Controller
{
    public function __invoke(LabelPrintJob $labelPrintJob, LabelRenderer $renderer): Response
    {
        Gate::authorize('print_labels');

        $fields = $labelPrintJob->payload['fields'] ?? [];

        return response($renderer->html($labelPrintJob->type ?? LabelType::Internal, $fields, (int) $labelPrintJob->copies))
            ->header('Content-Type', 'text/html; charset=UTF-8');
    }
}
