<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FerzlAccountReport extends Model
{
    protected $table = 'tbl_ferzl_account_report';

    protected $fillable = [
        'organization_id',
        'is_received',
        'not_received_reason',
        'received_at',
        'has_access',
        'responsible_phone',
        'note',
        'reported_by_user_id',
    ];

    protected $casts = [
        'is_received' => 'boolean',
        'has_access' => 'boolean',
        'received_at' => 'date:Y-m-d',
    ];

    public function organization()
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'id');
    }

    public function reportedBy()
    {
        return $this->belongsTo(User::class, 'reported_by_user_id', 'id');
    }
}
