<?php

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

/*
 * Same table/behaviour as Sanctum's token model, except that the bookkeeping
 * "last_used_at" UPDATE that Sanctum issues on *every* authenticated request is
 * throttled to once per `sanctum.last_used_throttle` seconds per token.
 *
 * Nothing in this application reads last_used_at and token expiration is based on
 * created_at, so authentication / authorization are unaffected; it removes one
 * write (plus redo-log flush and row lock) from nearly every API call.
 * Set SANCTUM_LAST_USED_THROTTLE=0 to restore the stock always-write behaviour.
 */
class PersonalAccessToken extends SanctumPersonalAccessToken
{
    use \App\Models\Concerns\FastDateSerialization;

    protected $table = 'personal_access_tokens';

    public function save(array $options = [])
    {
        $throttle = (int) config('sanctum.last_used_throttle', 60);

        if ($throttle > 0 && $this->exists && array_keys($this->getDirty()) === ['last_used_at']) {
            $previous = $this->getOriginal('last_used_at');

            if ($previous !== null && $this->last_used_at !== null
                && abs($this->last_used_at->getTimestamp() - $previous->getTimestamp()) < $throttle) {
                return true;
            }
        }

        return parent::save($options);
    }
}
