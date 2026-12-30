<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProductResource\Pages;
use App\Models\Product;
use App\Models\Material;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';
    protected static ?string $navigationLabel = 'Готовые изделия';
    protected static ?string $modelLabel = 'Изделие';
    protected static ?string $pluralModelLabel = 'Изделия';
    protected static ?int $navigationSort = 2;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Group::make()
                    ->schema([

                        // СЕКЦИЯ 1: ОСНОВНАЯ ИНФОРМАЦИЯ
                        Forms\Components\Section::make('Основная информация')
                            ->schema([
                                Forms\Components\TextInput::make('name')
                                    ->label('Наименование изделия / детали')
                                    ->required()
                                    ->maxLength(255),

                                Forms\Components\TextInput::make('sku')
                                    ->label('Артикул / Чертеж')
                                    ->unique(ignoreRecord: true)
                                    ->required()
                                    ->maxLength(255),

                                Forms\Components\Select::make('type')
                                    ->label('Тип изделия')
                                    ->options([
                                        'detail' => '⚙️ Деталь (Изготавливаемая)',
                                        'assembly' => '🏗️ Сборка (Из нескольких деталей)',
                                    ])
                                    ->required()
                                    ->live(),
                            ])->columns(2),

                        // СЕКЦИЯ 1.1: ЧЕРТЕЖИ
                        Forms\Components\Section::make('Конструкторская документация')
                            ->description('Загрузите чертёж (или несколько листов) — он будет автоматически подставлен в производственный паспорт при печати заказа. Поддерживаются изображения и PDF.')
                            ->schema([
                                Forms\Components\FileUpload::make('drawing_files')
                                    ->label('Файлы чертежа')
                                    ->disk('public')
                                    ->directory('drawings')
                                    ->multiple()
                                    ->reorderable()
                                    ->acceptedFileTypes(['image/png', 'image/jpeg', 'application/pdf'])
                                    ->maxSize(20480) // 20 МБ на файл
                                    ->downloadable()
                                    ->openable()
                                    ->helperText('Можно прикрепить несколько листов — при печати паспорта каждый выведется отдельной страницей, в том порядке, в котором они здесь расположены.'),
                            ]),

                        // СЕКЦИЯ 2: BOM (МАТЕРИАЛЫ)
                        Forms\Components\Section::make('Нормы расхода сырья и комплектации (BOM)')
                            ->description('Выберите параметры материала и укажите габариты заготовки для авторасчета')
                            ->visible(fn (Get $get) => $get('type') === 'detail')
                            ->schema([
                                Forms\Components\Repeater::make('productMaterials')
                                    ->relationship('productMaterials')
                                    ->schema([
                                        Forms\Components\Select::make('material_type')
                                            ->label('Тип проката / Покупное')
                                            ->options([
                                                'Пруток' => '🔩 Пруток',
                                                'Труба' => '🧪 Труба',
                                                'Плита' => '⬜ Плита / Лист',
                                                'Покупное изделие' => '📦 Покупное изделие',
                                            ])
                                            ->required()
                                            ->live(),

                                        Forms\Components\Select::make('material_grade')
                                            ->label('Марка стали / Наименование')
                                            ->options(function (Get $get) {
                                                $type = $get('material_type');
                                                if (!$type) return [];

                                                return Material::where('name', $type)
                                                    ->whereNotNull('grade')
                                                    ->distinct()
                                                    ->pluck('grade', 'grade')
                                                    ->toArray();
                                            })
                                            ->searchable()
                                            ->required()
                                            ->live()
                                            ->disabled(fn (Get $get) => !$get('material_type')),

                                        // Показывается ТОЛЬКО для проката (Пруток, Труба, Плита)
                                        Forms\Components\Select::make('material_id')
                                            ->label('Профиль / Сортамент со склада')
                                            ->options(function (Get $get) {
                                                $type = $get('material_type');
                                                $grade = $get('material_grade');
                                                if (!$type || !$grade) return [];

                                                return Material::where('name', $type)
                                                    ->where('grade', $grade)
                                                    ->get()
                                                    ->mapWithKeys(function ($mat) {
                                                        $sizeInfo = '';
                                                        if ($mat->name === 'Плита' && $mat->thickness) {
                                                            $sizeInfo = " (Толщина: {$mat->thickness} мм)";
                                                        }
                                                        if (in_array($mat->name, ['Пруток', 'Труба']) && $mat->diameter) {
                                                            $sizeInfo = " (Ø {$mat->diameter} мм)";
                                                        }
                                                        return [$mat->id => "ID {$mat->id}{$sizeInfo}"];
                                                    })
                                                    ->toArray();
                                            })
                                            ->searchable()
                                            ->preload()
                                            ->live()
                                            // Обязательно только для проката. Для покупных изделий это поле НЕ ВИДНО
                                            ->required(fn (Get $get) => $get('material_type') !== 'Покупное изделие')
                                            ->visible(fn (Get $get) => $get('material_type') !== 'Покупное изделие')
                                            ->disabled(fn (Get $get) => !$get('material_grade')),

                                        Forms\Components\Grid::make(2)
                                            ->schema([
                                                Forms\Components\TextInput::make('detail_length')
                                                    ->label('Длина заготовки (мм)')
                                                    ->numeric()
                                                    ->minValue(1)
                                                    ->required()
                                                    ->live(onBlur: true)
                                                    ->placeholder('150')
                                                    ->afterStateUpdated(fn (Get $get, Set $set) => self::calculateBomRate($get, $set)),

                                                Forms\Components\TextInput::make('detail_width')
                                                    ->label('Ширина заготовки (мм)')
                                                    ->numeric()
                                                    ->minValue(1)
                                                    ->required()
                                                    ->live(onBlur: true)
                                                    ->placeholder('200')
                                                    ->visible(fn (Get $get) => $get('material_type') === 'Плита')
                                                    ->afterStateUpdated(fn (Get $get, Set $set) => self::calculateBomRate($get, $set)),
                                            ])
                                            ->visible(fn (Get $get) => filled($get('material_id')) && $get('material_type') !== 'Покупное изделие'),

                                        Forms\Components\TextInput::make('consumption_rate')
                                            ->label(fn (Get $get) => match ($get('material_type')) {
                                                'Плита' => 'Итого расход (м²)',
                                                'Покупное изделие' => 'Количество на 1 деталь (шт.)',
                                                default => 'Итого расход (пог. м)',
                                            })
                                            ->numeric()
                                            ->required()
                                            ->disabled(fn (Get $get) => $get('material_type') !== 'Покупное изделие')
                                            ->dehydrated()
                                            ->prefix('📊')
                                            ->visible(fn (Get $get) => match ($get('material_type')) {
                                                'Покупное изделие' => filled($get('material_grade')),
                                                default => filled($get('material_id')),
                                            }),
                                    ])
                                    ->columns(3)
                                    ->defaultItems(0)
                                    ->addActionLabel('Добавить позицию в спецификацию')
                                    // Подставляем material_id для "Покупного изделия" непосредственно
                                    // перед тем, как Filament сохранит строку через relationship().
                                    // Делать это через mutateFormDataBeforeCreate/Save в Page-классах
                                    // БЕСПОЛЕЗНО: relationship-репитеры сохраняются отдельным
                                    // вызовом saveRelationships(), минуя $data формы.
                                    ->mutateRelationshipDataBeforeCreateUsing(fn (array $data): array => self::resolvePurchasedMaterialId($data))
                                    ->mutateRelationshipDataBeforeSaveUsing(fn (array $data): array => self::resolvePurchasedMaterialId($data)),
                            ]),

                        // СЕКЦИЯ 3: СОСТАВ СБОРКИ
                        Forms\Components\Section::make('Состав сборочной единицы')
                            ->description('Укажите, из каких вложенных деталей состоит данная сборка')
                            ->visible(fn (Get $get) => $get('type') === 'assembly')
                            ->schema([
                                Forms\Components\Repeater::make('assembly_components')
                                    ->schema([
                                        Forms\Components\Select::make('component_product_id')
                                            ->label('Входящая деталь / узел')
                                            ->options(function (Get $get) {
                                                $currentId = $get('../../id');

                                                return Product::where('type', 'detail')
                                                    ->when($currentId, fn ($query) => $query->where('id', '!=', $currentId))
                                                    ->get()
                                                    // ИСПРАВЛЕНО: раньше в выпадающем списке было видно только
                                                    // название детали (name), а у разных чертежей название может
                                                    // повторяться — было невозможно понять, какую именно деталь
                                                    // выбираешь. Теперь рядом всегда виден номер чертежа (sku).
                                                    ->mapWithKeys(fn (Product $product) => [
                                                        $product->id => $product->sku
                                                            ? "{$product->name} (чертёж {$product->sku})"
                                                            : $product->name,
                                                    ]);
                                            })
                                            ->searchable()
                                            ->preload()
                                            ->required(),

                                        Forms\Components\TextInput::make('component_quantity')
                                            ->label('Количество на 1 сборку (шт)')
                                            ->numeric()
                                            ->integer()
                                            ->minValue(1)
                                            ->default(1)
                                            ->required(),
                                    ])
                                    ->columns(2)
                                    ->defaultItems(0)
                                    ->addActionLabel('Добавить деталь в состав сборки')
                                    // Это НЕ relationship-репитер: состав сборки сохраняется
                                    // вручную в pivot-таблицу через afterCreate()/afterSave()
                                    // в Pages\CreateProduct и Pages\EditProduct. Поэтому поле
                                    // нельзя дегидрировать в атрибуты модели Product —
                                    // такой колонки в таблице products нет.
                                    ->dehydrated(false),
                            ]),

                        // СЕКЦИЯ 3.1: ВРЕМЯ НА ФИНАЛЬНУЮ СБОРКУ
                        Forms\Components\Section::make('Время на финальную сборку')
                            ->description('Норма времени на саму операцию сборки узла (не путать со временем изготовления вложенных деталей — оно указывается в техпроцессе каждой детали отдельно)')
                            ->visible(fn (Get $get) => $get('type') === 'assembly')
                            ->schema([
                                Forms\Components\Grid::make(2)
                                    ->schema([
                                        Forms\Components\TextInput::make('assembly_piece_time')
                                            ->label('Штучное время Тшт (мин)')
                                            ->helperText('Время на сборку 1 узла')
                                            ->numeric()
                                            ->default(0.00)
                                            ->minValue(0)
                                            ->prefix('⏱️'),

                                        Forms\Components\TextInput::make('assembly_prep_time')
                                            ->label('Подг.-закл. время Тпз (мин)')
                                            ->helperText('Разовое время на партию (наладка стенда и т.д.)')
                                            ->numeric()
                                            ->default(0.00)
                                            ->minValue(0)
                                            ->prefix('⚙️'),
                                    ]),
                            ]),

                        // СЕКЦИЯ 4: ТЕХПРОЦЕСС
                        Forms\Components\Section::make('Технологический маршрут (Техпроцесс)')
                            ->description('Составьте пошаговый маршрут обработки детали и укажите нормы времени')
                            ->visible(fn (Get $get) => $get('type') === 'detail')
                            ->schema([
                                Forms\Components\Repeater::make('operations')
                                    ->relationship('operations')
                                    ->schema([
                                        Forms\Components\TextInput::make('operation_number')
                                            ->label('№ Опер.')
                                            ->numeric()
                                            ->required()
                                            ->disabled()
                                            ->dehydrated()
                                            ->default(function (Get $get) {
                                                $items = $get('../operations') ?? [];
                                                return (count($items) + 1) * 10;
                                            }),

                                        Forms\Components\Select::make('operation_name')
                                            ->label('Название операции')
                                            ->options([
                                                'Заготовительная' => '🪓 Заготовительная',
                                                'Токарная' => '🌀 Токарная',
                                                'Фрезерная' => '🪵 Фрезерная',
                                                'Токарно-фрезерная' => '🔄 Токарно-фрезерная',
                                                'Электроэрозия' => '⚡ Электроэрозия',
                                                'Слесарная' => '🪛 Слесарная',
                                                'Сварочная' => '👨‍🏭 Сварочная',
                                                '3D печать' => '🖨️ 3D печать',
                                                'Подряд' => '🚚 Подряд (Сторонние работы)',
                                                'ОТК' => '🔍 Контроль (ОТК)',
                                            ])
                                            ->required()
                                            ->searchable()
                                            ->preload(),

                                        Forms\Components\TextInput::make('description')
                                            ->label('Технологическое описание / Переходы')
                                            ->placeholder('Точить в размер чертежа, снять фаски')
                                            ->maxLength(500),

                                        Forms\Components\Grid::make(3)
                                            ->schema([
                                                Forms\Components\TextInput::make('piece_time')
                                                    ->label('Штучное время Тшт (мин)')
                                                    ->numeric()
                                                    ->default(0.00)
                                                    ->minValue(0)
                                                    ->prefix('⏱️'),

                                                Forms\Components\TextInput::make('prep_time')
                                                    ->label('Время подготовки Тподг (мин)')
                                                    ->numeric()
                                                    ->default(0.00)
                                                    ->minValue(0)
                                                    ->prefix('⚙️'),

                                                Forms\Components\TextInput::make('comment')
                                                    ->label('Примечание / Особые отметки')
                                                    ->placeholder('Внимание на чистоту поверхности')
                                                    ->maxLength(255)
                                                    ->prefix('💬'),
                                            ]),
                                    ])
                                    ->columns(3)
                                    ->defaultItems(0)
                                    ->addActionLabel('Добавить операцию в маршрут')
                                    ->reorderable(true)
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (Set $set, $state) {
                                        if (!is_array($state)) return;

                                        $index = 1;
                                        foreach ($state as $key => $value) {
                                            $set("operations.{$key}.operation_number", $index * 10);
                                            $index++;
                                        }
                                    }),
                            ]),

                    ])->columnSpan(['lg' => 3]),

                // БОКОВАЯ ПАНЕЛЬ СТАТУСА
                // ВРЕМЕННО СКРЫТО по просьбе: блок "Активно для производства" пока
                // не используется в логике проекта и визуально мешает на форме.
                // Поле is_active в БД сохраняется (default: true), просто не
                // показывается и не редактируется на форме. Чтобы вернуть блок —
                // раскомментируй Forms\Components\Group ниже.
                //
                // Forms\Components\Group::make()
                //     ->schema([
                //         Forms\Components\Section::make('Статус')
                //             ->schema([
                //                 Forms\Components\Toggle::make('is_active')
                //                     ->label('Активно для производства')
                //                     ->default(true),
                //             ]),
                //     ])->columnSpan(['lg' => 1]),

            ])
            ->columns(3);
    }

    /**
     * Для позиции BOM с типом "Покупное изделие" самостоятельно находим
     * ID соответствующей записи в таблице materials по её наименованию (grade),
     * т.к. в форме для покупных изделий поле material_id скрыто от пользователя.
     */
    protected static function resolvePurchasedMaterialId(array $data): array
    {
        if (($data['material_type'] ?? null) === 'Покупное изделие') {
            $material = Material::where('name', 'Покупное изделие')
                ->where('grade', $data['material_grade'] ?? null)
                ->first();

            $data['material_id'] = $material?->id;
        }

        return $data;
    }

    public static function calculateBomRate(Get $get, Set $set): void
    {
        $type = $get('material_type');
        $length = floatval($get('detail_length'));
        $width = floatval($get('detail_width'));

        if (!$type || $length <= 0 || $type === 'Покупное изделие') {
            return;
        }

        if ($type === 'Плита') {
            if ($width > 0) {
                $areaSquareMeters = ($length * $width) / 1000000;
                $set('consumption_rate', round($areaSquareMeters, 5));
            } else {
                $set('consumption_rate', 0);
            }
        } else {
            $linearMeters = $length / 1000;
            $set('consumption_rate', round($linearMeters, 5));
        }
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('sku')
                    ->label('Чертеж / Артикул')
                    ->searchable()
                    ->sortable()
                    ->fontFamily('mono')
                    ->copyable(),

                Tables\Columns\TextColumn::make('name')
                    ->label('Наименование')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('type')
                    ->label('Тип')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'assembly' ? 'warning' : 'success')
                    ->formatStateUsing(fn (string $state) => $state === 'assembly' ? '📦 Сборка' : '🔩 Деталь'),

                Tables\Columns\TextColumn::make('id')
                    ->label('Состав спецификации')
                    ->badge()
                    ->color('info')
                    ->formatStateUsing(function (Product $record): string {
                        if ($record->type === 'assembly') {
                            $count = $record->components()->count();
                            return "Деталей: {$count} шт.";
                        }

                        $count = $record->productMaterials()->count();
                        return "Материалов: {$count} наим.";
                    }),
            ])
            ->filters([])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProducts::route('/'),
            'create' => Pages\CreateProduct::route('/create'),
            'edit' => Pages\EditProduct::route('/{record}/edit'),
        ];
    }

    public static function canViewAny(): bool
    {
        return auth()->user()->hasAnyRole(['admin', 'director', 'technologist']);
    }
}
