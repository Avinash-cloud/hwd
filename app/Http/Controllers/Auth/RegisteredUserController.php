<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\User;
use App\Services\Google\GoogleEventDispatcher;
use App\Services\Meta\MetaAttributionService;
use App\Services\Meta\MetaEventDispatcher;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    public function __construct(
        protected MetaEventDispatcher $metaDispatcher,
        protected MetaAttributionService $metaAttribution,
        protected GoogleEventDispatcher $googleDispatcher
    ) {}

    /**
     * Display the registration view.
     */
    public function create(): View
    {
        return view('auth.register');
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            ...$this->metaAttribution->getDbAttributionFields($request),
        ]);

        event(new Registered($user));

        // Automatically link any prior guest orders placed with this email
        Order::whereNull('user_id')
            ->where('guest_email', $user->email)
            ->update(['user_id' => $user->id, 'guest_email' => null]);

        Auth::login($user);

        $this->metaDispatcher->trackRegistration($user, 'email', $request, flashToBrowser: true);
        $this->googleDispatcher->trackRegistration($user, 'email', $request, flashToBrowser: true);

        return redirect(route('dashboard', absolute: false));
    }
}
