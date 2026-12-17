<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A "Book a demo" submission from the public landing page. */
class DemoRequest extends Model
{
    protected $fillable = ['name', 'email', 'phone', 'company', 'team_size', 'modules', 'message', 'status', 'ip'];
}