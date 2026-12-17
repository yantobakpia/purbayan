<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Filament\Notifications\Notification;

class Booking extends Model
{
    protected $fillable = [
        'room_id', 'user_id', 'renter_name', 'renter_email', 'renter_phone', 'department',
        'date', 'start_time', 'end_time', 'purpose', 'status', 'rejection_reason', 'admin_note', 'approved_by',
        'check_in_code', 'checked_in_at', 'permit_letter_path', 'recurring_token',
    ];

    protected $casts = [
        'date' => 'date',
        'checked_in_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function ($booking) {
            // No check-in code needed
        });

        static::created(function ($booking) {
            // Kirim notifikasi ke admin dan role yang boleh menyetujui peminjaman
            $admins = User::adminsWithPermission('peminjaman.approve');
            if ($admins->isNotEmpty()) {
                $adminBody = "{$booking->renter_name} mengajukan peminjaman ruangan {$booking->room->name} pada tanggal " . $booking->date->format('d M Y') . ".";

                Notification::make()
                    ->title('Peminjaman Baru!')
                    ->body($adminBody)
                    ->icon('heroicon-o-calendar')
                    ->info()
                    ->sendToDatabase($admins);

                \App\Services\WebPushService::sendToUsers($admins, [
                    'title' => 'Peminjaman Baru!',
                    'body'  => $adminBody,
                    'url'   => '/admin/bookings',
                    'tag'   => "booking-new-{$booking->id}",
                ]);
            }

            // Simpan notifikasi di database portal user
            if ($booking->user_id) {
                $user = User::find($booking->user_id);
                if ($user) {
                    $userBody = "Permohonan peminjaman ruangan {$booking->room->name} Anda untuk tanggal " . $booking->date->format('d M Y') . " telah diajukan dan sedang menunggu persetujuan admin.";

                    Notification::make()
                        ->title('Peminjaman Berhasil Diajukan')
                        ->body($userBody)
                        ->icon('heroicon-o-clock')
                        ->info()
                        ->sendToDatabase($user);
                }
            }
        });

        static::updating(function ($booking) {
            if ($booking->isDirty('status') && $booking->status === 'approved' && blank($booking->approved_by)) {
                $booking->approved_by = auth()->user()?->name ?? 'Admin';
            }
        });

        static::updated(function ($booking) {
            if ($booking->isDirty('status') && $booking->status === 'approved') {
                // Jika ini peminjaman berkala, setujui semua peminjaman berkala lainnya yang masih pending
                if ($booking->recurring_token) {
                    $others = static::where('recurring_token', $booking->recurring_token)
                        ->where('status', 'pending')
                        ->where('id', '!=', $booking->id)
                        ->get();

                    foreach ($others as $other) {
                        $other->update([
                            'status' => 'approved',
                            'admin_note' => $booking->admin_note,
                        ]);
                    }
                }

                // Cari booking pending lain pada ruangan dan tanggal yang sama
                $conflictingBookings = static::where('room_id', $booking->room_id)
                    ->whereDate('date', $booking->date)
                    ->where('status', 'pending')
                    ->where('id', '!=', $booking->id)
                    ->get();

                $start = \Carbon\Carbon::parse($booking->start_time)->format('H:i:s');
                $end = \Carbon\Carbon::parse($booking->end_time)->format('H:i:s');

                foreach ($conflictingBookings as $other) {
                    $otherStart = \Carbon\Carbon::parse($other->start_time)->format('H:i:s');
                    $otherEnd = \Carbon\Carbon::parse($other->end_time)->format('H:i:s');

                    // Jika bentrok waktu
                    if ($start < $otherEnd && $end > $otherStart) {
                        $other->update([
                            'status' => 'rejected',
                            'rejection_reason' => 'Jadwal bentrok dengan peminjaman lain yang telah disetujui.',
                        ]);
                    }
                }
            }

            if ($booking->isDirty('status') && $booking->user_id && in_array($booking->status, ['approved', 'rejected'])) {
                $user = User::find($booking->user_id);
                if ($user) {
                    $isApproved = $booking->status === 'approved';
                    $statusText = $isApproved ? 'DISETUJUI' : 'DITOLAK';
                    $color = $isApproved ? 'success' : 'danger';
                    $title = "Peminjaman Ruangan {$statusText}";
                    $timeStr = substr($booking->start_time, 0, 5) . ' - ' . substr($booking->end_time, 0, 5);
                    $approver = $booking->approved_by;

                    if ($isApproved) {
                        $body = "Permohonan peminjaman ruangan {$booking->room->name} Anda untuk tanggal " . $booking->date->format('d M Y') . " ({$timeStr} WIB) telah disetujui.";
                        if ($approver) {
                            $body .= "\n\nDisetujui oleh: {$approver}";
                        }
                    } else {
                        $reason = $booking->getAttribute('rejection_reason');
                        $body = "Permohonan peminjaman ruangan {$booking->room->name} Anda untuk tanggal " . $booking->date->format('d M Y') . " telah ditolak.";
                        if ($reason) {
                            $body .= "\n\nAlasan: {$reason}";
                        }
                    }

                    Notification::make()
                        ->title($title)
                        ->body($body)
                        ->icon($isApproved ? 'heroicon-o-check-circle' : 'heroicon-o-x-circle')
                        ->color($color)
                        ->sendToDatabase($user);

                    \App\Services\WebPushService::sendToUsers($user, [
                        'title' => $title,
                        'body'  => $body,
                        'url'   => '/user/bookings',
                        'tag'   => "booking-status-{$booking->id}",
                    ]);
                }
            }

            if ($booking->isDirty('status') && in_array($booking->status, ['approved', 'rejected'])) {
                if ($booking->status === 'approved') {
                    $message = "Halo, permohonan peminjaman ruangan Anda telah disetujui.\n\n"
                        . "Data Anda:\n"
                        . "Nama: {$booking->renter_name}\n"
                        . "Bidang/Tim: " . ($booking->department ?? '-') . "\n"
                        . "Ruangan: {$booking->room->name}\n"
                        . "Tanggal: " . $booking->date->format('d M Y') . "\n"
                        . "Waktu: " . substr($booking->start_time, 0, 5) . " - " . substr($booking->end_time, 0, 5) . " WIB\n"
                        . "Disetujui oleh: " . ($booking->approved_by ?? 'Admin') . "\n\n"
                        . "Terima kasih.";
                } else {
                    // Ambil alasan dari attribute array agar pasti terbaca nilai terbarunya
                    $reason = $booking->getAttribute('rejection_reason');
                    $message = "Halo {$booking->renter_name}, peminjaman ruangan {$booking->room->name} Anda untuk tanggal " . $booking->date->format('d M Y') . " (" . substr($booking->start_time, 0, 5) . " - " . substr($booking->end_time, 0, 5) . ") telah DITOLAK oleh admin.";
                    if ($reason) {
                        $message .= "\n\nAlasan: {$reason}";
                    }
                    $message .= "\n\nSilakan ajukan peminjaman kembali dengan jadwal atau ruangan lain.";
                }
                \App\Services\WhatsAppService::sendNotification($booking->renter_phone, $message);
            }
        });

        static::saved(function ($booking) {
            Room::syncAllStatuses();
        });

        static::deleted(function ($booking) {
            Room::syncAllStatuses();
        });
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Cek apakah ada bentrok jadwal dengan booking lain yang approved.
     * Dengan aturan jeda/buffer 1 jam setelah peminjaman.
     */
    public static function hasConflict(int $roomId, string $date, string $startTime, string $endTime, ?int $excludeId = null): bool
    {
        $start = \Carbon\Carbon::parse($startTime)->format('H:i:s');
        $end = \Carbon\Carbon::parse($endTime)->format('H:i:s');

        $existingBookings = static::where('room_id', $roomId)
            ->whereDate('date', $date)
            ->whereIn('status', ['approved', 'selesai'])
            ->where('id', '!=', $excludeId ?? 0)
            ->get();

        foreach ($existingBookings as $existing) {
            $existingStart = \Carbon\Carbon::parse($existing->start_time)->format('H:i:s');
            $existingEnd = \Carbon\Carbon::parse($existing->end_time)->format('H:i:s');

            if ($start < $existingEnd && $end > $existingStart) {
                return true;
            }
        }

        return false;
    }
}
