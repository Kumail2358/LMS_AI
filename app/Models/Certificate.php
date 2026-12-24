<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCampus;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** An issued certificate. It is never edited: a wrong one is cancelled and issued again. */
class Certificate extends Model
{
    use BelongsToCampus;

    protected $fillable = ['institution_id', 'campus_id', 'student_id', 'number', 'title', 'student_name', 'body', 'issued_on', 'issued_by',
        'cancelled_at', 'cancelled_by', 'cancel_reason'];
    protected $casts = ['issued_on' => 'date', 'cancelled_at' => 'datetime'];

    protected static function booted(): void
    {
        // Printed in the QR code. Long and random, so nobody can find certificates by guessing.
        static::creating(function (Certificate $certificate) {
            $certificate->token = Str::random(40);
        });
    }

    public function institution() { return $this->belongsTo(Institution::class); }
    public function student()     { return $this->belongsTo(Student::class); }
    public function issuer()      { return $this->belongsTo(User::class, 'issued_by'); }
    public function canceller()   { return $this->belongsTo(User::class, 'cancelled_by'); }

    public function scopeValid(Builder $query): void
    {
        $query->whereNull('cancelled_at');
    }

    public function getSerialAttribute(): string
    {
        return 'C-' . str_pad($this->number, 5, '0', STR_PAD_LEFT);
    }

    public function checkUrl(): string
    {
        return route('certificates.check', $this->token);
    }

    /** The check page's address as an SVG image, ready to put in a page. */
    public function qrCode(): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(180, 1), new SvgImageBackEnd())))->writeString($this->checkUrl());

        return substr($svg, strpos($svg, '<svg'));
    }
}
