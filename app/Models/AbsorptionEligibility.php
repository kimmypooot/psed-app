<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An eligibility that counts toward absorption (CSC-issued). A first-time entrant who used any other
 * eligibility (a PRC board licence, a driver's licence, ...) is not counted as absorbed.
 */
class AbsorptionEligibility extends Model
{
    protected $fillable = ['eligibility', 'updated_by'];

    /**
     * The eligibilities that count, as a lookup set (name => true), read once per request.
     *
     * @return array<string, true>
     */
    public static function names(): array
    {
        return once(fn () => array_fill_keys(self::pluck('eligibility')->all(), true));
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
