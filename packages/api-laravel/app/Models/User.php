<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToWorkspace;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'workspace_id', 'role', 'calendar_show_detail'])]
#[Hidden(['password', 'remember_token', 'calendar_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasApiTokens, Notifiable;
    use BelongsToWorkspace;

    protected function casts(): array
    {
        return [
            'email_verified_at'    => 'datetime',
            'password'             => 'hashed',
            'calendar_show_detail' => 'boolean',
        ];
    }

    /**
     * Return the personal calendar (ICS) token, generating it on first use.
     */
    public function ensureCalendarToken(): string
    {
        if (!$this->calendar_token) {
            $this->calendar_token = Str::random(48);
            $this->save();
        }

        return $this->calendar_token;
    }

    /**
     * Generate a fresh calendar token, invalidating any previously shared URL.
     */
    public function rotateCalendarToken(): string
    {
        $this->calendar_token = Str::random(48);
        $this->save();

        return $this->calendar_token;
    }
}
