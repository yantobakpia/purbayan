@props(['role'])

@php
    $users = $role->users()->orderBy('name')->get(['users.id', 'users.name', 'users.email', 'users.is_admin']);
    $granted = $role->permissions->pluck('name')->all();
    $total = count(\App\Support\PermissionRegistry::all());

    // Nama grup tampil sebagai judul, jadi kata yang sama dibuang dari label item.
    $shortLabel = function (string $label, string $groupLabel): string {
        $text = $label;

        foreach (preg_split('/[^a-z0-9]+/i', mb_strtolower($groupLabel), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $text = preg_replace('/\b'.preg_quote($word, '/').'\b/i', ' ', $text);
        }

        $text = trim(preg_replace('/\s+/', ' ', $text));

        return $text === '' ? $label : mb_strtoupper(mb_substr($text, 0, 1)).mb_substr($text, 1);
    };

    $groups = collect(\App\Support\PermissionRegistry::GROUPS)
        ->map(fn (array $group) => [
            'label' => $group['label'],
            'items' => array_map(
                fn (string $name) => $shortLabel($group['permissions'][$name], $group['label']),
                array_values(array_intersect(array_keys($group['permissions']), $granted)),
            ),
        ])
        ->filter(fn (array $group) => $group['items'] !== []);
@endphp

<div class="space-y-4">
    <x-filament::section
        heading="Permission"
        :description="count($granted).' dari '.$total.' permission aktif'"
    >
        @if ($groups->isEmpty())
            <p class="text-sm text-gray-500 dark:text-gray-400">Role ini belum memiliki permission.</p>
        @else
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                @foreach ($groups as $group)
                    <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                        <p class="text-xs font-semibold text-gray-600 dark:text-gray-300">{{ $group['label'] }}</p>
                        <div class="mt-2 space-y-1">
                            @foreach ($group['items'] as $item)
                                <div class="flex items-center gap-2 text-sm text-gray-800 dark:text-gray-200">
                                    <x-filament::icon
                                        icon="heroicon-m-check"
                                        class="h-4 w-4 shrink-0 text-primary-600 dark:text-primary-400"
                                    />
                                    <span>{{ $item }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </x-filament::section>

    <x-filament::section
        heading="Akun Pengguna"
        :description="$users->count().' akun memakai role ini'"
    >
        @if ($users->isEmpty())
            <p class="text-sm text-gray-500 dark:text-gray-400">Belum ada akun dengan role ini.</p>
        @else
            <div>
                @foreach ($users as $user)
                    <div class="flex flex-col gap-1 border-t border-gray-200 py-3 first:border-t-0 sm:flex-row sm:items-center sm:justify-between dark:border-gray-700">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium text-gray-950 dark:text-white">{{ $user->name }}</p>
                            <p class="truncate text-xs text-gray-500 dark:text-gray-400">{{ $user->email }}</p>
                        </div>
                        <x-filament::badge :color="$user->is_admin ? 'warning' : 'gray'" size="sm" class="self-start sm:ms-auto">
                            {{ $user->is_admin ? 'Admin' : 'User' }}
                        </x-filament::badge>
                    </div>
                @endforeach
            </div>
        @endif
    </x-filament::section>
</div>
