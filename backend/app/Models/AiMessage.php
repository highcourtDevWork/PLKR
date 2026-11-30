<?php

namespace App\Models;

use App\Enums\AiMessageRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One turn of a conversation. Append-only (created_at only). Tokens are set on assistant messages.
 * Every column is set by ConversationService, so nothing is mass-assignable.
 *
 * @property AiMessageRole $role
 * @property array<string, mixed>|null $meta
 * @property Carbon|null $created_at
 */
class AiMessage extends Model
{
    public const UPDATED_AT = null;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'input_tokens' => null,
        'output_tokens' => null,
        'meta' => null,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => AiMessageRole::class,
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'meta' => 'array',
        ];
    }

    /** @return BelongsTo<AiConversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'ai_conversation_id');
    }
}
