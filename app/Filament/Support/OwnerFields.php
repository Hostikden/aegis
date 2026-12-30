<?php

namespace App\Filament\Support;

use App\Models\Counterparty;
use App\Models\Order;
use Filament\Forms;

/** Поля «чей материал» — общие для строки поступления и партии. */
class OwnerFields
{
    public static function make(): array
    {
        return [
            Forms\Components\Select::make('owner_type')
                ->label('Чей материал')
                ->options(['own' => 'Покупной (наш)', 'customer' => 'Давальческий'])
                ->required()
                ->live(),
            Forms\Components\Select::make('owner_counterparty_id')
                ->label('Заказчик (владелец)')
                ->options(fn () => Counterparty::whereIn('type', ['customer', 'both'])->orderBy('name')->pluck('name', 'id'))
                ->searchable()
                ->visible(fn (Forms\Get $get) => $get('owner_type') === 'customer')
                ->required(fn (Forms\Get $get) => $get('owner_type') === 'customer'),
            Forms\Components\Select::make('reserved_for_order_id')
                ->label('Под какой заказ')
                ->options(fn () => Order::orderByDesc('id')->pluck('order_number', 'id'))
                ->searchable()
                ->helperText('Давальческий материал без заказа в производство не пойдёт. Заказ можно назначить позже на вкладке «Партии».'),
        ];
    }
}
