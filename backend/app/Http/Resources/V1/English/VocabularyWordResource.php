<?php

namespace App\Http\Resources\V1\English;

use App\Models\VocabularyWord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A word with the user's own progress; load `progress` constrained to that user.
 *
 * @mixin VocabularyWord
 */
class VocabularyWordResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'word' => $this->word,
            'part_of_speech' => $this->part_of_speech,
            'cefr_level' => $this->cefr_level,
            'domain' => $this->domain,
            'ipa' => $this->ipa,
            'definition' => $this->definition,
            'example' => $this->example,
            'status' => $this->progress?->status, // null = not met yet
        ];
    }
}
