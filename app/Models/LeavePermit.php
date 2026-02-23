<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\User;

class LeavePermit extends Model
{
    protected $fillable = [
        'user_id',
        'start_date',
        'end_date',
        'days_requested',
        'reason',
        'attachment_path',
        'status',
    ];
    public function user()
    {
        return $this->belongsTo(User::class);
    }
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }
    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }
    public function scopeRejected($query)
    {
        return $query->where('status', 'rejected');
    }
}
