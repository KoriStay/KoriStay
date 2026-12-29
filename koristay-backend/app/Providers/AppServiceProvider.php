<?php

namespace App\Providers;

use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Facades\Actions;
use Symfony\Component\HttpFoundation\Response;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        App::singleton(TenantContext::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::shouldBeStrict(! App::isProduction());

        // Guests choose their own name, which must not become a link in the owner's email.
        Markdown::withSecuredEncoding();

        // `composer dev` also starts the Nuxt apps. The backend only serves the API, so its own Vite is left out.
        if (File::isDirectory(base_path('../koristay-frontend'))) {
            DevCommands::except('vite');
            foreach (['marketing', 'sites', 'console'] as $frontend) {
                DevCommands::register('npm --prefix ../koristay-frontend run dev:'.$frontend, $frontend);
            }
        }

        VerifyEmail::createUrlUsing(fn (User $user) => rtrim(config('app.url'), '/').URL::temporarySignedRoute(
            'verification.verify', now()->addMinutes(60),
            ['ulid' => $user->ulid, 'hash' => sha1($user->getEmailForVerification())],
            absolute: false,
        ));

        ResetPassword::toMailUsing(fn (User $user, string $token) => (new MailMessage)
            ->subject('Reset your KoriStay password')
            ->line('Enter this one-time code in KoriStay to reset your password.')
            ->line($token)
            ->line('The code expires in '.config('auth.passwords.users.expire').' minutes. Ignore this email if you did not request it.'));

        // Tenant authority is only applicable within the resolved ERP workspace.
        Gate::before(function (User $user, string $ability): ?bool {
            $tenantId = app(TenantContext::class)->id();
            if (! $tenantId || ! request()->is('api/erp/*') ||
                ! in_array('permission:'.$ability, request()->route()->gatherMiddleware(), true)) {
                return null;
            }
            $membership = request()->attributes->get('membership');
            if ($user->is_super_admin || ($membership?->user_id === $user->id && $membership->tenant_id === $tenantId && $membership->is_owner)) {
                return true;
            }

            return null;
        });

        RateLimiter::for('api', function (Request $request) {
            // One console screen loads several lists at once, so signed-in accounts get more room than visitors.
            return $request->user()
                ? Limit::perMinute(300)->by('user|'.$request->user()->id)
                : Limit::perMinute(60)->by('visitor|'.$request->ip());
        });

        // Each photo can be 10 MB and is processed on the server.
        RateLimiter::for('media-upload', function (Request $request) {
            return Limit::perMinute(30)->by('media|'.$request->user()?->id);
        });

        // Booking sites read many calendars from a few servers, so only wrong addresses count.
        RateLimiter::for('calendar-export', function (Request $request) {
            return Limit::perMinute(30)->by('calendar|'.$request->ip())->after(fn (Response $response) => $response->getStatusCode() === 404);
        });

        RateLimiter::for('booking-lookup', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        // Each booking emails an unverified address and holds a unit, so count bookings per inbox and per visitor.
        // Rejected dates do not count, because guests may need several tries.
        RateLimiter::for('guest-booking', function (Request $request) {
            $email = $request->input('guest_email');
            // "name+1@" reaches the same inbox as "name@", and Gmail also ignores dots.
            $inbox = is_string($email) ? preg_replace('/\+.*(?=@)/', '', Str::lower(trim($email))) : '';
            if (str_ends_with($inbox, '@gmail.com')) {
                $inbox = str_replace('.', '', Str::before($inbox, '@')).'@gmail.com';
            }

            // One IPv6 connection owns a whole /64 network.
            $visitor = Str::after((string) $request->ip(), '::ffff:');
            if (str_contains($visitor, ':')) {
                $visitor = bin2hex(substr((string) inet_pton($visitor), 0, 8));
            }
            $booked = fn (Response $response) => $response->isSuccessful();

            return [
                Limit::perHour(5)->by('inbox|'.$inbox)->after($booked),
                Limit::perHour(5)->by('visitor|'.$request->header('X-Tenant').'|'.$visitor)->after($booked),
            ];
        });

        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(Str::lower((string) $request->input('email')).'|'.$request->ip());
        });

        if ($this->app->runningInConsole()) {
            Actions::registerCommands();
        }
    }
}
