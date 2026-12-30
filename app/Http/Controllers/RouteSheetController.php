<?php

namespace App\Http\Controllers;

use App\Models\Product;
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

        // Нормы времени берутся из текущей техкарты детали по номеру операции.
        $product = preg_match('/\(чёртеж (.*)\)/u', $task->operation_name, $s)
            ? Product::with(['operations', 'productMaterials.material'])->where('sku', $s[1])->first()
            : null;

        $times = $tasks->mapWithKeys(function (ProductionTask $t) use ($product) {
            if ($t->equipment_type === 'Сборка') {
                return [$t->id => ['prep' => $product?->assembly_prep_time, 'piece' => $product?->assembly_piece_time]];
            }

            $operation = preg_match('/Опер\. (.+?) \[/u', $t->operation_name, $n)
                ? $product?->operations->first(fn ($o) => (string) $o->operation_number === $n[1])
                : null;

            return [$t->id => ['prep' => $operation?->prep_time, 'piece' => $operation?->piece_time]];
        });

        return view('print.route-sheet', ['task' => $task, 'order' => $task->order, 'tasks' => $tasks, 'times' => $times, 'product' => $product,
            // Фактически списанные партии; до списания — партии, назначенные под заказ.
            'debits' => \App\Models\MaterialDebit::with(['lot.ownerCounterparty', 'material'])
                ->where('order_id', $task->order_id)->where('product_id', $product?->id)->get(),
            'reserved' => \App\Models\MaterialLot::with(['ownerCounterparty', 'material'])
                ->where('reserved_for_order_id', $task->order_id)
                ->whereIn('material_id', $product?->productMaterials->pluck('material_id') ?? [])->get()]);
    }
}
