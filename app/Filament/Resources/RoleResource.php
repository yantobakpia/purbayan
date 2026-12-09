<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RoleResource\Pages;
use App\Support\PermissionRegistry;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class RoleResource extends Resource
{
    protected static ?string $model = Role::class;

    protected static ?string $navigationIcon = 'heroicon-o-shield-check';
    protected static ?string $navigationGroup = 'Sistem';
    protected static ?string $navigationLabel = 'Role & Permission';
    protected static ?string $modelLabel = 'Role';
    protected static ?string $pluralModelLabel = 'Role';
    protected static ?int $navigationSort = 90;

    public const PERMISSION_FIELD_PREFIX = 'permissions_';

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('role.view') ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->can('role.create') ?? false;
    }

    public static function canEdit(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return auth()->user()?->can('role.update') ?? false;
    }

    public static function canView(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return auth()->user()?->can('role.view') ?? false;
    }

    public static function canDelete(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return (auth()->user()?->can('role.delete') ?? false)
            && ! static::isProtected($record);
    }

    public static function canDeleteAny(): bool
    {
        return auth()->user()?->can('role.delete') ?? false;
    }

    public static function isProtected(Role $role): bool
    {
        return in_array($role->name, PermissionRegistry::PROTECTED_ROLES, true);
    }

    /**
     * Pull the per-group permission checkboxes out of form data.
     *
     * @param  array<string, mixed>  $data
     * @return array<int, string>
     */
    public static function extractPermissions(array &$data): array
    {
        $names = [];

        foreach (array_keys(PermissionRegistry::GROUPS) as $group) {
            $field = self::PERMISSION_FIELD_PREFIX . $group;

            $names = array_merge($names, (array) ($data[$field] ?? []));

            unset($data[$field]);
        }

        return array_values(array_intersect($names, PermissionRegistry::all()));
    }

    public static function form(Form $form): Form
    {
        /** @var Role|null $record */
        $record = $form->getRecord();
        $isAdminRole = $record instanceof Role && $record->name === 'Admin';
        $canManagePermissions = auth()->user()?->can('permission.manage') ?? false;

        return $form->schema([
            Forms\Components\Section::make('Informasi Role')
                ->schema([
                    Forms\Components\TextInput::make('name')
                        ->label('Nama Role')
                        ->required()
                        ->maxLength(125)
                        ->unique(table: config('permission.table_names.roles'), column: 'name', ignoreRecord: true)
                        ->disabled($isAdminRole)
                        ->helperText($isAdminRole ? 'Nama role Admin tidak dapat diubah.' : null),
                    Forms\Components\Textarea::make('description')
                        ->label('Deskripsi')
                        ->rows(2)
                        ->maxLength(255)
                        ->columnSpanFull(),
                ])
                ->columns(1),

            Forms\Components\Section::make('Permission')
                ->description('Centang hak akses yang boleh dimiliki role ini.')
                ->schema(
                    collect(PermissionRegistry::GROUPS)
                        ->map(fn (array $group, string $key) => Forms\Components\CheckboxList::make(
                            self::PERMISSION_FIELD_PREFIX . $key
                        )
                            ->label($group['label'])
                            ->options($group['permissions'])
                            ->columns(2)
                            ->bulkToggleable()
                            ->disabled(! $canManagePermissions || $isAdminRole))
                        ->values()
                        ->all()
                )
                ->columns(1),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Nama')
                    ->searchable()
                    ->sortable()
                    ->badge()
                    ->color(fn (Role $record) => static::isProtected($record) ? 'danger' : 'primary'),
                Tables\Columns\TextColumn::make('description')
                    ->label('Deskripsi')
                    ->limit(60)
                    ->placeholder('-'),
                Tables\Columns\TextColumn::make('users_count')
                    ->label('Jumlah Pengguna')
                    ->counts('users')
                    ->badge(),
                Tables\Columns\TextColumn::make('permissions_count')
                    ->label('Jumlah Permission')
                    ->counts('permissions')
                    ->badge(),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i')
                    ->toggleable(),
            ])
            ->defaultSort('name')
            ->actions([
                Tables\Actions\ViewAction::make()
                    ->label('Lihat Detail')
                    ->modalHeading(fn (Role $record) => "Role {$record->name}")
                    ->modalDescription(fn (Role $record) => $record->description ?: 'Tanpa deskripsi')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->modalWidth('4xl')
                    ->modalContent(fn (Role $record) => view('filament.role-detail', [
                        'role' => $record->loadMissing('permissions'),
                    ])),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->visible(fn (Role $record) => ! static::isProtected($record))
                    ->mountUsing(fn ($form) => $form->fill([
                        'random_word' => collect(['HAPUS', 'KONFIRMASI', 'SETUJU', 'YAKIN', 'BENAR', 'BERSIHKAN', 'PERMANEN', 'MUTLAK', 'LANJUT', 'OKEY'])->random(),
                    ]))
                    ->form([
                        Forms\Components\Hidden::make('random_word'),
                        Forms\Components\TextInput::make('confirm_word')
                            ->label(fn (Forms\Get $get) => "Ketik kata \"" . $get('random_word') . "\" untuk mengonfirmasi")
                            ->required()
                            ->rules([
                                fn (Forms\Get $get) => function (string $attribute, $value, $fail) use ($get) {
                                    if (strtoupper($value) !== $get('random_word')) {
                                        $fail('Kata konfirmasi tidak cocok.');
                                    }
                                },
                            ]),
                    ]),
            ])
            ->bulkActions([])
            ->checkIfRecordIsSelectableUsing(fn (Role $record) => ! static::isProtected($record));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRoles::route('/'),
            'create' => Pages\CreateRole::route('/create'),
            'edit' => Pages\EditRole::route('/{record}/edit'),
        ];
    }
}
