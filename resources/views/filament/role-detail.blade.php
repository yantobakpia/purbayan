@props(['role'])

@php
    $users = $role->users()->orderBy('name')->get(['users.id', 'users.name', 'users.email', 'users.is_admin']);
    $granted = $role->permissions->pluck('name')->all();
    $groups = collect(\App\Support\PermissionRegistry::GROUPS)
        ->map(fn (array $group) => [
            'label' => $group['label'],
            'granted' => array_values(array_intersect(array_keys($group['permissions']), $granted)),
            'labels' => $group['permissions'],
        ])
        ->filter(fn (array $group) => $group['granted'] !== []);
@endphp

<div class="space-y-4">
    <x-filament::section
        heading="Permission"
        :description="count($granted) . ' dari ' . count(\App\Support\PermissionRegistry::all()) . ' permission'"
        collapsible
    >
        @if ($groups->isEmpty())
            <p class="text-sm text-gray-500 dark:text-gray-400">Role ini belum memiliki permission.</p>
        @else
            <div class="space-y-3">
                @foreach ($groups as $group)
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                            {{ $group['label'] }}
                        </p>
                        <div class="mt-1 flex flex-wrap gap-1.5">
                            @foreach ($group['granted'] as $name)
                                <x-filament::badge color="success" size="sm">
                                    {{ $group['labels'][$name] }}
                                </x-filament::badge>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </x-filament::section>

    <x-filament::section
        heading="Akun Pengguna"
        :description="$users->count() . ' akun memakai role ini'"
        collapsible
    >
        @if ($users->isEmpty())
            <p class="text-sm text-gray-500 dark:text-gray-400">Belum ada akun dengan role ini.</p>
        @else
            <div class="overflow-hidden rounded-lg border border-gray-200 dark:border-white/10">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-left dark:bg-white/5">
                        <tr>
                            <th class="px-3 py-2 font-medium">#</th>
                            <th class="px-3 py-2 font-medium">Nama</th>
                            <th class="px-3 py-2 font-medium">Email</th>
                            <th class="px-3 py-2 font-medium">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($users as $user)
                            <tr class="border-t border-gray-200 dark:border-white/10">
                                <td class="px-3 py-2 text-gray-500 dark:text-gray-400">{{ $loop->iteration }}</td>
                                <td class="px-3 py-2">{{ $user->name }}</td>
                                <td class="px-3 py-2">{{ $user->email }}</td>
                                <td class="px-3 py-2">{{ $user->is_admin ? 'Admin' : 'User' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</div>
