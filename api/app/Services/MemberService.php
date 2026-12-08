<?php

namespace App\Services;

use App\Models\Fixture;
use App\Models\Member;
use App\Models\MemberToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Member accounts (design: Auth and Account): sign up by phone or email with
 * a 6-digit code, sign in, reset a password, and the account itself. Every
 * RuntimeException message is written for the visitor.
 */
class MemberService
{
    public const CODES = ['234' => 'ng', '233' => 'gh', '254' => 'ke', '256' => 'ug'];

    private const CODE_MINUTES = 15;

    /** "+234" and "0803 123 4567" → "2348031234567"; null when it isn't a phone number. */
    public static function phone(string $cc, string $number): ?string
    {
        $d = preg_replace('/\D/', '', $number);
        $d = ltrim($d, '0');
        if (str_starts_with($d, $cc)) {
            $d = substr($d, strlen($cc));
        }

        return strlen($d) >= 9 && strlen($d) <= 10 ? $cc.$d : null;
    }

    /** The phone digits or the lower-case email a request is about. */
    public static function target(array $in): string
    {
        if (($in['via'] ?? '') === 'phone') {
            $p = self::phone((string) ($in['cc'] ?? '234'), (string) ($in['phone'] ?? ''));
            if (! $p) {
                throw new RuntimeException('Enter your phone number without the first 0, for example 803 123 4567.');
            }

            return $p;
        }
        $e = mb_strtolower(trim((string) ($in['email'] ?? '')));
        if (! filter_var($e, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Enter an email address like you@example.com.');
        }

        return $e;
    }

    private static function isPhone(string $target): bool
    {
        return ctype_digit($target);
    }

    public static function find(string $target): ?Member
    {
        return Member::where(self::isPhone($target) ? 'phone' : 'email', $target)->first();
    }

    public static function masked(string $target): string
    {
        return self::isPhone($target) ? '+'.substr($target, 0, 3).' '.substr($target, 3, 3).' *** '.substr($target, -4)
            : preg_replace('/^(.).*(@.*)$/', '$1***$2', $target);
    }

    // ---------- codes ----------

    public function sendCode(string $target, string $purpose): void
    {
        $recent = DB::table('member_codes')->where('target', $target)->where('created_at', '>', now()->subHour())->count();
        if ($recent >= 5) {
            throw new RuntimeException('Too many codes for this number or email in the last hour. Please try again later.');
        }
        $last = DB::table('member_codes')->where('target', $target)->where('purpose', $purpose)->latest('id')->first();
        if ($last && now()->diffInSeconds($last->created_at, true) < 45) {
            throw new RuntimeException('We just sent a code. Please wait a minute before asking for another.');
        }
        $code = (string) random_int(100000, 999999);
        $text = "Your FootballPredict code is {$code}. It expires in ".self::CODE_MINUTES.' minutes. Never share it with anyone.';
        if (self::isPhone($target)) {
            $this->text($target, $text);
        } else {
            try {
                Mail::raw($text, fn ($m) => $m->to($target)->subject('Your FootballPredict code: '.$code));
            } catch (\Throwable $e) {
                Log::warning('member email code: '.$e->getMessage());
                throw new RuntimeException('We could not send the email just now. Please try again in a minute.');
            }
        }
        DB::table('member_codes')->where('target', $target)->where('purpose', $purpose)->delete();
        DB::table('member_codes')->insert(['target' => $target, 'purpose' => $purpose, 'code_hash' => Hash::make($code), 'expires_at' => now()->addMinutes(self::CODE_MINUTES), 'created_at' => now()]);
    }

    private function text(string $phone, string $text): void
    {
        $cfg = config('footballpredict.sms');
        if (! $cfg['termii_url'] || ! $cfg['termii_key']) {
            if (app()->environment('local', 'testing')) {
                Log::info("member code for {$phone}: {$text}");

                return;
            }
            throw new RuntimeException('We can’t send texts yet. Please use your email for now.');
        }
        try {
            $res = Http::timeout(20)->acceptJson()->post(rtrim($cfg['termii_url'], '/').'/api/sms/send', [
                'api_key' => $cfg['termii_key'], 'to' => $phone, 'from' => $cfg['sender'], 'sms' => $text, 'type' => 'plain', 'channel' => $cfg['channel'],
            ]);
            if (! $res->successful()) {
                Log::warning('termii: '.$res->status().' '.$res->body());
                throw new RuntimeException('send failed');
            }
        } catch (\Throwable $e) {
            throw new RuntimeException('We could not send the text just now. Please try again in a minute, or use your email.');
        }
    }

    /** True when the code is right; counts wrong tries and throws after five. */
    public function checkCode(string $target, string $purpose, string $code, bool $consume = true): void
    {
        $row = DB::table('member_codes')->where('target', $target)->where('purpose', $purpose)->latest('id')->first();
        if (! $row || now()->greaterThan($row->expires_at)) {
            throw new RuntimeException('That code has expired. Ask for a new one.');
        }
        if ($row->attempts >= 5) {
            throw new RuntimeException('Too many wrong codes. Ask for a new one.');
        }
        if (! Hash::check($code, $row->code_hash)) {
            DB::table('member_codes')->where('id', $row->id)->increment('attempts');
            throw new RuntimeException('That code is not right. Check the message and try again.');
        }
        if ($consume) {
            DB::table('member_codes')->where('id', $row->id)->delete();
        }
    }

    // ---------- sessions ----------

    public function issue(Member $m, ?string $device, ?string $ip): string
    {
        $plain = Str::random(64);
        $m->tokens()->create(['token_hash' => hash('sha256', $plain), 'device' => $device ? mb_substr($device, 0, 120) : null, 'ip' => $ip, 'last_used_at' => now(), 'created_at' => now()]);

        return $plain;
    }

    public static function fromToken(?string $plain): ?MemberToken
    {
        if (! $plain) {
            return null;
        }
        $t = MemberToken::with('member')->where('token_hash', hash('sha256', $plain))->first();
        if ($t && (! $t->last_used_at || $t->last_used_at->lt(now()->subMinutes(10)))) {
            $t->forceFill(['last_used_at' => now()])->save();
        }

        return $t;
    }

    // ---------- the account page ----------

    public function me(Member $m, MemberToken $current): array
    {
        $prefs = $m->prefs ?? [];
        $saved = Fixture::with(['league', 'home', 'away', 'predictions'])->whereIn('id', DB::table('member_saved')->where('member_id', $m->id)->pluck('fixture_id'))
            ->where('kickoff_at', '>', now()->subHours(3))->orderBy('kickoff_at')->get();

        return [
            'member' => [
                'name' => $m->name, 'initials' => self::initials($m->name), 'email' => $m->email, 'phone' => $m->maskedPhone(),
                'phone_verified' => $m->phone_verified_at !== null, 'email_verified' => $m->email_verified_at !== null,
                'country' => $m->country, 'plan' => $m->plan, 'since' => $m->created_at->format('F Y'),
                'whatsapp' => $m->whatsapp, 'two_step' => $m->two_step,
                'leagues' => $prefs['leagues'] ?? [], 'alerts' => $prefs['alerts'] ?? ['wa' => $m->whatsapp], 'odds' => $prefs['odds'] ?? 'dec',
                'pause_until' => $prefs['pause_until'] ?? null,
            ],
            'saved' => $saved->map(function (Fixture $f) {
                $main = $f->predictions->firstWhere('market', 'MAIN');

                return ['id' => $f->id, 'kickoff' => $f->kickoff_at->toIso8601ZuluString(), 'match' => $f->home->name.' v '.$f->away->name, 'league' => $f->league->name, 'path' => $f->path(), 'tip' => $main?->selection, 'odds' => $main?->odds];
            })->values()->all(),
            'devices' => $m->tokens()->orderByDesc('last_used_at')->get()->map(fn (MemberToken $t) => [
                'id' => $t->id, 'device' => $t->device ?: 'A browser', 'last_used_at' => $t->last_used_at?->toIso8601ZuluString(), 'current' => $t->id === $current->id,
            ])->all(),
            'vip_price' => \App\Models\Setting::get('vip_price'),
        ];
    }

    public static function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];

        return mb_strtoupper(mb_substr($parts[0] ?? '', 0, 1).mb_substr(count($parts) > 1 ? end($parts) : '', 0, 1)) ?: 'FP';
    }
}
