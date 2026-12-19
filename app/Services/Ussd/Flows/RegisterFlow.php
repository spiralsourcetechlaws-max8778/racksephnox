<?php
namespace App\Services\Ussd\Flows;
use App\Models\User;
use App\Services\Ussd\UssdContext;
use App\Services\Ussd\UssdResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class RegisterFlow extends AbstractFlow
{
    public function name(): string { return 'register'; }

    public function enter(UssdContext $ctx): UssdResponse
    {
        $ctx->setFlow($this->name());
        $ctx->setState('name');
        return UssdResponse::con('Enter your full name:');
    }

    public function input(UssdContext $ctx, string $segment): UssdResponse
    {
        return match ($ctx->state()) {
            'name' => $this->onName($ctx, $segment),
            'pin'  => $this->onPin($ctx, $segment),
            default => $this->finish($ctx, 'Invalid input.'),
        };
    }

    private function onName(UssdContext $ctx, string $raw): UssdResponse
    {
        $name = trim($raw);
        if (strlen($name) < 3) {
            return $this->finish($ctx, 'Name too short. Please dial *384*50280# again.');
        }
        $ctx->put('name', $name);
        $ctx->setState('pin');
        return UssdResponse::con('Set 4-digit Transaction PIN:');
    }

    private function onPin(UssdContext $ctx, string $pin): UssdResponse
    {
        if (!preg_match('/^\d{4}$/', $pin)) {
            return $this->finish($ctx, 'PIN must be exactly 4 digits. Please dial again.');
        }

        $name  = $ctx->get('name', 'User');
        $email = "ussd_{$ctx->normalizedPhone}@racksephnox.com";

        if (User::where('email', $email)->exists()) {
            return $this->finish(
                $ctx,
                'This number is already registered. Dial *384*50280# to login.'
            );
        }

        try {
            User::create([
                'name'            => $name,
                'email'           => $email,
                'phone'           => $ctx->phoneNumber,
                'password'        => Hash::make(Str::random(12)),
                'transaction_pin' => Hash::make($pin),
                'kyc_status'      => 'pending',
                'is_active'       => true,
            ]);

            return $this->finish(
                $ctx,
                "Registration successful, {$name}!\n"
                . "Your PIN is set.\n"
                . 'Dial *384*50280# to start using Racksephnox.'
            );
        } catch (\Throwable $e) {
            Log::error('USSD registration failed', [
                'phone' => $ctx->phoneNumber,
                'error' => $e->getMessage(),
            ]);
            return $this->finish($ctx, 'Registration failed. Please try again later.');
        }
    }
}
