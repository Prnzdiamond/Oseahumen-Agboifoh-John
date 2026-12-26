<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A contact key (see ContactKey) that must never be messaged again. */
class Suppression extends Model
{
    protected $fillable = ['key', 'reason'];
}
