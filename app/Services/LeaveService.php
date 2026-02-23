<?php

namespace App\Services;

use App\Models\LeavePermit;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class LeaveService
{
    private const QUOTA = 12;
    public function getAllLeaves(int $perPage = 10)
    {
        return LeavePermit::with('user')->latest()->paginate($perPage);
    }
    public function getMyLeaves(User $user, int $perPage = 10)
    {
        return $user->leavePermits()->latest()->paginate($perPage);
    }
    public function getById(User $user, int $id): LeavePermit
    {
        $leave = LeavePermit::findOrFail($id);
        if ($user->isEmployee() && $leave->user_id !== $user->id) {
            abort(403, 'Forbidden');
        }
        return $leave;
    }

    public function create(User $user, array $data, UploadedFile $attachment): LeavePermit
    {
        // hitung jumlah hari
        $startDate     = \Carbon\Carbon::parse($data['start_date']);
        $endDate       = \Carbon\Carbon::parse($data['end_date']);
        $daysRequested = $startDate->diffInDays($endDate) + 1;

        // cek barangkali tabrakan
        $hasOverlap = $user->leavePermits()
            ->where('status', '!=', 'rejected')
            ->where(function ($q) use ($data) {
                $q->where('start_date', '<=', $data['end_date'])
                    ->where('end_date', '>=', $data['start_date']);
            })
            ->exists();

        if ($hasOverlap) {
            throw ValidationException::withMessages([
                'date' => 'Leave request overlaps with existing leave.',
            ]);
        }

        // cek kuota
        $this->checkQuota($user, $daysRequested, $startDate->year);
        $path = $attachment->store('attachments', 'public');

        return LeavePermit::create([
            'user_id'         => $user->id,
            'start_date'      => $data['start_date'],
            'end_date'        => $data['end_date'],
            'days_requested'  => $daysRequested,
            'reason'          => $data['reason'],
            'attachment_path' => $path,
            'status'          => 'pending',
        ]);
    }

    public function updateStatus(User $user, int $id, string $status): LeavePermit
    {
        // guard tambahan
        if (!$user->isAdmin()) {
            abort(403, 'Forbidden');
        }
        $leave = LeavePermit::findOrFail($id);

        // update hanyajika masih pending
        if ($leave->status !== 'pending') {
            throw ValidationException::withMessages([
                'status' => 'Leave request has already been processed.',
            ]);
        }

        $leave->update(['status' => $status]);

        return $leave->fresh();
    }

    // cek kuota
    private function checkQuota(User $user, int $daysRequested, int $year): void
    {
        $used = $user->leavePermits()
            ->where('status', 'approved')
            ->whereYear('start_date', $year)
            ->sum('days_requested');

        if (($used + $daysRequested) > self::QUOTA) {
            throw ValidationException::withMessages([
                'quota' => "Insufficient leave quota. Remaining: " . (self::QUOTA - $used) . " days.",
            ]);
        }
    }
}
