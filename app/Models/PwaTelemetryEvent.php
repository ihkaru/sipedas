<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PwaTelemetryEvent extends Model
{
    public $timestamps = false;

    public const TYPE_SCREEN_VIEW = 'screen_view';

    public const TYPE_NAVIGATION = 'navigation';

    public const TYPE_ACTION = 'action';

    public const TYPE_FUNNEL = 'funnel';

    public const TYPE_WEB_VITAL = 'web_vital';

    public const TYPE_ERROR = 'error';

    public const TYPE_LIFECYCLE = 'lifecycle';

    public const TYPE_API_PERF = 'api_perf';

    public const ALLOWED_TYPES = [
        self::TYPE_SCREEN_VIEW,
        self::TYPE_NAVIGATION,
        self::TYPE_ACTION,
        self::TYPE_FUNNEL,
        self::TYPE_WEB_VITAL,
        self::TYPE_ERROR,
        self::TYPE_LIFECYCLE,
        self::TYPE_API_PERF,
    ];

    protected $fillable = [
        'client_event_id',
        'user_id',
        'session_id',
        'event_type',
        'event_name',
        'screen_name',
        'prev_screen',
        'duration_ms',
        'display_mode',
        'theme',
        'platform',
        'app_version',
        'viewport_w',
        'network_type',
        'properties',
        'occurred_at',
        'received_at',
    ];

    protected $casts = [
        'properties' => 'array',
        'duration_ms' => 'integer',
        'viewport_w' => 'integer',
        'occurred_at' => 'datetime',
        'received_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
