<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use App\Services\Purchasing\PurchaseOrderDocumentRenderer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Printable purchase order. Shows costs, so it needs both the view policy and view_cost.
 */
class PurchaseOrderDocumentController extends Controller
{
    public function __invoke(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderDocumentRenderer $renderer): Response
    {
        Gate::authorize('view', $purchaseOrder);
        abort_unless($request->user()?->can('view_cost'), 403);

        return response($renderer->render($purchaseOrder), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
