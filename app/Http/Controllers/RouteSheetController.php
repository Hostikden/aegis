<?php

namespace App\Http\Controllers;

use App\Models\ProductionTask;

class RouteSheetController extends Controller
{
    /** Сопроводительный лист одной детали с отметками о выполненных операциях. */
    public function show(ProductionTask $task)
    {
        abort_unless(auth()->user()->hasAnyRole(['admin', 'director', 'manager', 'technologist', 'storekeeper', 'worker']), 403);

        // Деталь = заказ + номер Item + чертёж (у позиции-сборки Item общий).
        $drawing = preg_match('/\(чёртеж .*\)/u', $task->operation_name, $m) ? $m[0] : null;

        $tasks = ProductionTask::with('operator')
            ->where('order_id', $task->order_id)
            ->where('item_number', $task->item_number)
            ->orderBy('id')
            ->get()
            ->filter(fn (ProductionTask $t) => ! $drawing || str_contains($t->operation_name, $drawing));

        return view('print.route-sheet', ['task' => $task, 'order' => $task->order, 'tasks' => $tasks]);
    }
}
