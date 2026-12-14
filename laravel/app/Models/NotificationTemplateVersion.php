<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Foundation (M00): immutable template history row (for rollback). */
class NotificationTemplateVersion extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'notification_template_versions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'version' => 'integer'];
    }
}
