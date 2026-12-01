<?php

namespace App;

use App\Models\PlatformFailure;
use Closure;
use Throwable;

class DocumentOperations
{
    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $operation
     * @return TResult
     */
    public function capture(int $businessId, string $channel, string $subject, ?int $subjectId, Closure $operation): mixed
    {
        try {
            return $operation();
        } catch (Throwable $exception) {
            rescue(fn () => PlatformFailure::create([
                'business_id' => $businessId,
                'channel' => $channel,
                'subject' => $subject,
                'subject_id' => $subjectId,
                'error_type' => class_basename($exception),
            ]));

            throw $exception;
        }
    }
}
