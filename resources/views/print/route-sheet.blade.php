<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Сопроводительный лист — Item {{ $task->item_number }}</title>
    <style>
        body { font-family: Arial, sans-serif; color: #000; background: #fff; margin: 20px; font-size: 13px; }
        h1 { font-size: 20px; text-align: center; text-transform: uppercase; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
        th, td { border: 1px solid #000; padding: 7px; vertical-align: top; }
        th { background: #f2f2f2; }
        .done { background: #ecfdf5; }
        @page { size: A4 landscape; margin: 10mm; }
        @media print { body { margin: 0; } }
    </style>
</head>
<body>
    @php
        $clean = fn (string $name) => trim(preg_replace('/^[^|]*\|\s*/u', '', $name));
        $local = fn ($date) => $date?->copy()->timezone('Europe/Moscow')->format('d.m.Y H:i');
    @endphp

    <h1>Сопроводительный лист</h1>
    <table>
        <tr>
            <td><b>Заказ:</b> № {{ $order->order_number }}</td>
            <td><b>Item:</b> {{ $task->item_number }}</td>
            <td><b>Количество:</b> {{ $task->quantity_to_do }} шт.</td>
            <td><b>Дата начала:</b> {{ $order->created_at->format('d.m.Y') }}</td>
            <td><b>Срок сдачи:</b> {{ $order->deadline?->format('d.m.Y') ?? '—' }}</td>
        </tr>
        <tr>
            <td colspan="5"><b>Выполнено операций:</b> {{ $tasks->where('status', 'completed')->count() }} из {{ $tasks->count() }}</td>
        </tr>
    </table>

    <table>
        <tr>
            <th>Операция</th><th>Статус</th><th>Начало</th><th>Окончание</th><th>Т подг, мин</th><th>Т шт, мин</th>
            <th>Годно</th><th>Брак</th><th>Исполнитель</th><th>Подпись</th>
        </tr>
        @foreach ($tasks as $t)
            <tr class="{{ $t->status === 'completed' ? 'done' : '' }}">
                <td>{{ $clean($t->operation_name) }}</td>
                <td>{{ ['pending' => 'В очереди', 'in_progress' => 'В работе', 'completed' => 'Выполнена'][$t->status] ?? $t->status }}</td>
                <td>{{ $local($t->started_at) }}</td>
                <td>{{ $local($t->completed_at) }}</td>
                <td>{{ $times[$t->id]['prep'] ?? '—' }}</td>
                <td>{{ $times[$t->id]['piece'] ?? '—' }}</td>
                <td>{{ $t->status === 'completed' ? ($t->quantity_done ?: max(0, $t->quantity_to_do - $t->quantity_scrapped)) : '' }}</td>
                <td>{{ $t->status === 'completed' ? (int) $t->quantity_scrapped : '' }}</td>
                <td>{{ $t->operator?->name }}</td>
                <td></td>
            </tr>
        @endforeach
    </table>
</body>
</html>
