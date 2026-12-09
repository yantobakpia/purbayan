<?php

namespace App\Filament\Widgets;

use App\Models\Booking;
use App\Models\Complaint;
use App\Models\Room;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatsOverview extends BaseWidget
{
    public static function canView(): bool
    {
        return static::can('peminjaman.view') || static::can('keluhan.view') || static::can('ruangan.view');
    }

    protected static function can(string $permission): bool
    {
        return auth()->user()?->can($permission) ?? false;
    }

    protected function getStats(): array
    {
        Room::syncAllStatuses();

        $stats = [];

        if (static::can('peminjaman.view')) {
            $rentedToday = Booking::whereIn('status', ['approved', 'selesai'])
                ->whereDate('date', today())
                ->count();

            $stats[] = Stat::make('Ruangan Disewa Hari Ini', $rentedToday)
                ->description('Peminjaman hari ini')
                ->descriptionIcon('heroicon-m-calendar-days')
                ->color('success');

            $stats[] = Stat::make('Peminjaman Menunggu', Booking::where('status', 'pending')->count())
                ->description('Perlu persetujuan admin')
                ->descriptionIcon('heroicon-m-clock')
                ->color('warning');
        }

        if (static::can('keluhan.view')) {
            $stats[] = Stat::make('Keluhan Belum Ditangani', Complaint::where('status', 'pending')->count())
                ->description('Keluhan masuk')
                ->descriptionIcon('heroicon-m-chat-bubble-left-ellipsis')
                ->color('danger');
        }

        if (static::can('ruangan.view') || static::can('peminjaman.view')) {
            $popularRoom = Room::withCount(['bookings as approved_bookings_count' => function ($query) {
                    $query->whereIn('status', ['approved', 'selesai']);
                }])
                ->orderBy('approved_bookings_count', 'desc')
                ->first();

            $hasApprovedBookings = $popularRoom && $popularRoom->approved_bookings_count > 0;
            $popularRoomDescription = $hasApprovedBookings
                ? 'Sering dipinjam (' . $popularRoom->approved_bookings_count . ' kali disetujui)'
                : 'Belum ada peminjaman disetujui';

            $stats[] = Stat::make('Ruangan Terpopuler', $hasApprovedBookings ? $popularRoom->name : '-')
                ->description($popularRoomDescription)
                ->descriptionIcon('heroicon-m-fire')
                ->color('primary');
        }

        return $stats;
    }
}
