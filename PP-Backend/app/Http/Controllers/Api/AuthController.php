<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Deliveries;
use App\Services\OrderPayments;
use App\Services\PayWayException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

class AuthController extends Controller
{
    private const MIN_PASSWORD_LENGTH = 6;

    // bcrypt ignores everything past 72 bytes, so a longer new password would only seem stronger
    private const MAX_NEW_PASSWORD_BYTES = 72;

    // sign-in stays lenient for passwords set before the limit existed
    private const MAX_PASSWORD_LENGTH = 128;

    // users table column sizes
    private const MAX_NAME_LENGTH = 100;
    private const MAX_EMAIL_LENGTH = 150;
    private const MAX_LOCATION_LENGTH = 100;

    /** Wrong reset codes allowed per email before the code is thrown away. */
    private const RESET_ATTEMPTS = 5;

    /** Shape the client expects inside the `user` key. */
    private function userPayload(User $user): array
    {
        return [
            'id'       => (int) $user->id,
            'name'     => $user->name,
            'email'    => $user->email,
            'location' => $user->location ?? '',
            'avatar'   => filled($user->avatar)
                ? url('uploads/avatars/'.rawurlencode($user->avatar))
                : '',
        ];
    }

    private function signedIn(User $user, string $message)
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'user'    => $this->userPayload($user),
            'token'   => $user->createToken('ios-app')->plainTextToken,
        ]);
    }

    private function fail(string $message, int $status = 422)
    {
        return response()->json(['success' => false, 'message' => $message], $status);
    }

    private function newPasswordProblem(string $password): ?string
    {
        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            return 'Use at least '.self::MIN_PASSWORD_LENGTH.' characters.';
        }

        if (strlen($password) > self::MAX_NEW_PASSWORD_BYTES) {
            return 'That password is too long.';
        }

        return null;
    }

    public function register(Request $request)
    {
        $name     = trim($request->input('name', ''));
        $email    = trim($request->input('email', ''));
        $password = trim($request->input('password', ''));
        $location = trim($request->input('location', ''));

        if ($name === '' || $email === '' || $password === '') {
            return $this->fail('Name, email and password are required.');
        }

        if (mb_strlen($name) > self::MAX_NAME_LENGTH
            || mb_strlen($email) > self::MAX_EMAIL_LENGTH
            || mb_strlen($location) > self::MAX_LOCATION_LENGTH) {
            return $this->fail('Name, email or city is too long.');
        }

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->fail('Invalid email format.');
        }

        if ($problem = $this->newPasswordProblem($password)) {
            return $this->fail($problem);
        }

        if (User::where('email', $email)->exists()) {
            return $this->fail('Email already registered.');
        }

        $user = User::create([
            'name'     => $name,
            'email'    => $email,
            'password' => $password,   // hashed by the model cast
            'location' => $location,
        ]);

        return $this->signedIn($user, 'Registration successful.');
    }

    public function login(Request $request)
    {
        $email    = trim($request->input('email', ''));
        $password = trim($request->input('password', ''));

        if ($email === '' || $password === '') {
            return $this->fail('Email and password are required.');
        }

        // no account can match, so don't spend a hash check on it
        if (mb_strlen($email) > self::MAX_EMAIL_LENGTH || mb_strlen($password) > self::MAX_PASSWORD_LENGTH) {
            return $this->fail('Invalid email or password.');
        }

        $user = User::where('email', $email)->first();

        // bcrypt hashes written by the old PHP backend verify fine here.
        // 422 rather than 401: the app treats 401 as "your saved session expired"
        if (! $user || ! Hash::check($password, $user->password)) {
            return $this->fail('Invalid email or password.');
        }

        return $this->signedIn($user, 'Login successful.');
    }

    public function me(Request $request)
    {
        return response()->json([
            'success' => true,
            'user'    => $this->userPayload($request->user()),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Signed out.',
        ]);
    }

    /**
     * Emails a 6-digit code (stored hashed in password_reset_tokens). The answer
     * is the same whether or not the account exists, so this can't be used to
     * find out who has one.
     */
    public function forgotPassword(Request $request)
    {
        $email = trim((string) $request->input('email', ''));

        if (mb_strlen($email) > self::MAX_EMAIL_LENGTH || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->fail('Invalid email format.');
        }

        $sent = response()->json([
            'success' => true,
            'message' => "If an account uses that email, we've sent it a reset code.",
        ]);

        $user = User::where('email', $email)->first();

        if (! $user) {
            return $sent;
        }

        if (! $this->issueCode($user)) {
            return $this->fail("We couldn't send the reset email right now. Please try again later.", 503);
        }

        return $sent;
    }

    public function resetPassword(Request $request)
    {
        $email    = trim((string) $request->input('email', ''));
        $code     = trim((string) $request->input('code', ''));
        $password = trim((string) $request->input('password', ''));

        if ($email === '' || $code === '' || $password === '') {
            return $this->fail('Email, code and new password are required.');
        }

        if (mb_strlen($email) > self::MAX_EMAIL_LENGTH || strlen($code) > 6) {
            return $this->fail('That code is wrong or has expired.');
        }

        if ($problem = $this->newPasswordProblem($password)) {
            return $this->fail($problem);
        }

        $user = User::where('email', $email)->first();

        // anyone can guess the placeholder code, and these accounts open customers' addresses
        if (filled(config('auth.otp_placeholder')) && ($user?->isAdmin() || $user?->isDriver())) {
            return $this->fail('That code is wrong or has expired.');
        }

        if ($refusal = $this->rejectCode($email, $code)) {
            return $refusal;
        }

        if (! $user) {
            return $this->fail('That code is wrong or has expired.');
        }

        $user->password = $password;   // hashed by the model cast
        $user->save();

        // a reset signs every device out
        $user->tokens()->delete();
        $this->forgetCode($email);

        return response()->json([
            'success' => true,
            'message' => 'Password updated. You can sign in with it now.',
        ]);
    }

    /** Sends the signed-in user a code for changing their password. */
    public function sendPasswordCode(Request $request)
    {
        if (! $this->issueCode($request->user())) {
            return $this->fail("We couldn't send the reset email right now. Please try again later.", 503);
        }

        return response()->json([
            'success' => true,
            'message' => "We've sent a code to your email.",
        ]);
    }

    public function changePassword(Request $request)
    {
        $user     = $request->user();
        $code     = trim((string) $request->input('code', ''));
        $password = trim((string) $request->input('password', ''));

        if ($code === '' || $password === '') {
            return $this->fail('Code and new password are required.');
        }

        if (strlen($code) > 6) {
            return $this->fail('That code is wrong or has expired.');
        }

        if ($problem = $this->newPasswordProblem($password)) {
            return $this->fail($problem);
        }

        if ($refusal = $this->rejectCode($user->email, $code)) {
            return $refusal;
        }

        $user->password = $password;   // hashed by the model cast
        $user->save();

        // other devices have to sign in again; this one stays signed in
        $user->tokens()->whereKeyNot($user->currentAccessToken()->id)->delete();
        $this->forgetCode($user->email);

        return response()->json([
            'success' => true,
            'message' => 'Password updated.',
        ]);
    }

    /**
     * Removes the account and everything that belongs to it. Orders the shop
     * is already working on, or has been paid for, have to be finished first;
     * ones still waiting for confirmation go with the account.
     */
    public function deleteAccount(Request $request, OrderPayments $payments, Deliveries $deliveries)
    {
        $user     = $request->user();
        $password = trim((string) $request->input('password', ''));

        if (mb_strlen($password) > self::MAX_PASSWORD_LENGTH || ! Hash::check($password, $user->password)) {
            return $this->fail('That password is incorrect.');
        }

        // or the only way back into the dashboard could be deleted from a phone
        if ($user->isAdmin()) {
            return $this->fail('Admin accounts can only be removed from the admin panel.', 403);
        }

        if ($deliveries->unfinishedBusiness($user) !== null) {
            return $this->fail('You still have a delivery to finish or cash to hand in. Please settle that with the shop first.');
        }

        // close open PayWay transactions first, so a saved QR code can't be paid for an order that's gone
        try {
            foreach ($user->orders()->where('status', 'pending')->where('payment_status', '!=', 'paid')->get() as $order) {
                $payments->settle($order);
            }
        } catch (PayWayException $e) {
            Log::error('PayWay close failed while deleting an account', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return $this->fail("We couldn't cancel your open payment with ABA PayWay. Please try again.", 502);
        }

        $inProgress = $user->orders()
            ->whereIn('status', ['pending', 'confirmed', 'preparing', 'inTransit'])
            ->where(fn ($query) => $query->where('status', '!=', 'pending')->orWhere('payment_status', 'paid'))
            ->exists();

        if ($inProgress) {
            return $this->fail("You have an order that's paid or on its way. You can delete your account once it has been delivered, or contact us and we'll help.");
        }

        $avatar = $user->avatar;

        DB::transaction(function () use ($user) {
            // one at a time, so each plant's cached rating is recalculated
            $user->reviews()->get()->each->delete();
            $user->tokens()->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();

            // orders, saved plants, notifications, reports and blocks cascade from the row;
            // finished deliveries stay without a name (see User::booted)
            $user->delete();
        });

        if (filled($avatar)) {
            @unlink(public_path('uploads/avatars/'.basename($avatar)));
        }

        return response()->json([
            'success' => true,
            'message' => 'Your account has been deleted.',
        ]);
    }

    public function updateProfile(Request $request)
    {
        $name = trim($request->input('name', ''));

        if ($name === '') {
            return $this->fail('Name is required.');
        }

        if (mb_strlen($name) > self::MAX_NAME_LENGTH) {
            return $this->fail('That name is too long.');
        }

        $request->user()->update(['name' => $name]);

        return response()->json([
            'success' => true,
            'message' => 'Profile updated.',
            'name'    => $name,
        ]);
    }

    public function uploadAvatar(Request $request)
    {
        $user        = $request->user();
        $imageBase64 = $request->input('image_base64', '');

        if ($imageBase64 === '') {
            return $this->fail('Missing image.');
        }

        $imageData = base64_decode($imageBase64, true);

        if ($imageData === false) {
            return $this->fail('Invalid image data.');
        }

        $filename  = "user{$user->id}_".time().'.jpg';
        $directory = public_path('uploads/avatars');

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        if (file_put_contents($directory.'/'.$filename, $imageData) === false) {
            return $this->fail('Failed to save image.', 500);
        }

        $user->update(['avatar' => $filename]);

        return response()->json([
            'success'    => true,
            'message'    => 'Avatar updated.',
            'avatar_url' => url('uploads/avatars/'.rawurlencode($filename)),
        ]);
    }

    /**
     * Stores a fresh 6-digit code for the user (hashed) and emails it. While
     * `auth.otp_placeholder` is set, that code is used and nothing is sent.
     */
    private function issueCode(User $user): bool
    {
        $placeholder = (string) config('auth.otp_placeholder');
        $code        = $placeholder !== '' ? $placeholder : (string) random_int(100000, 999999);
        $minutes     = $this->resetMinutes();

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $user->email],
            ['token' => Hash::make($code), 'created_at' => now()]
        );

        if ($placeholder !== '') {
            return true;
        }

        try {
            Mail::raw(
                "Your Plant Farm password reset code is {$code}. It expires in {$minutes} minutes.\n\n"
                ."If you didn't ask to reset your password, you can ignore this email.",
                fn ($message) => $message->to($user->email)->subject('Your Plant Farm reset code')
            );
        } catch (Throwable $e) {
            Log::error('Password reset email failed', ['exception' => $e]);
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();

            return false;
        }

        return true;
    }

    /** Null when the code is the one last issued for this email, otherwise the refusal to return. */
    private function rejectCode(string $email, string $code)
    {
        $attempts = $this->attemptsKey($email);

        if (RateLimiter::tooManyAttempts($attempts, self::RESET_ATTEMPTS)) {
            return $this->fail('Too many wrong codes. Request a new code later.', 429);
        }

        $row = DB::table('password_reset_tokens')->where('email', $email)->first();

        $valid = $row
            && Carbon::parse($row->created_at)->addMinutes($this->resetMinutes())->isFuture()
            && Hash::check($code, $row->token);

        if ($valid) {
            return null;
        }

        RateLimiter::hit($attempts, $this->resetMinutes() * 60);

        if (RateLimiter::tooManyAttempts($attempts, self::RESET_ATTEMPTS)) {
            DB::table('password_reset_tokens')->where('email', $email)->delete();
        }

        return $this->fail('That code is wrong or has expired.');
    }

    private function forgetCode(string $email): void
    {
        DB::table('password_reset_tokens')->where('email', $email)->delete();
        RateLimiter::clear($this->attemptsKey($email));
    }

    private function attemptsKey(string $email): string
    {
        return 'password-reset:'.mb_strtolower($email);
    }

    private function resetMinutes(): int
    {
        return (int) config('auth.passwords.users.expire', 60);
    }
}
