<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\User;
use App\Support\PersonName;
use App\Support\Photo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;

/** "My profile": photo, name, short bio and password – for every signed-in user. */
class ProfileController extends Controller
{
    public function edit(Request $request)
    {
        return view('profile.edit', ['u' => $request->user()]);
    }

    public function update(Request $request)
    {
        $u = $request->user();
        $d = $request->validate(PersonName::rules() + [
            'bio' => 'nullable|max:500',
            'photo' => 'nullable|image|max:4096',
            'remove_photo' => 'boolean',
        ]);
        if ($request->hasFile('photo')) {
            $old = $u->avatar_path;
            $u->avatar_path = Photo::storeSquare($request->file('photo')->getRealPath(), 'avatars/'.$u->id.'-'.time().'.jpg');
            if ($old) {
                Storage::disk('local')->delete($old);
            }
        } elseif ($request->boolean('remove_photo') && $u->avatar_path) {
            Storage::disk('local')->delete($u->avatar_path);
            $u->avatar_path = null;
        }
        $u->fill(collect($d)->only(['first_name', 'middle_name', 'last_name', 'suffix', 'no_middle_name'])->all() + ['bio' => $d['bio'] ?? null])->save();

        return back()->with('ok', 'Profile saved.');
    }

    public function password(Request $request)
    {
        $u = $request->user();
        $request->validate([
            'current_password' => 'required|current_password',
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);
        $u->forceFill(['password' => Hash::make($request->password), 'must_change_password' => false])->save();

        return back()->with('ok', 'Password changed.');
    }

    /** Profile photos are private: the owner, staff, and people who share a conversation with them. */
    public function photo(User $user)
    {
        $me = auth()->user();
        // Staff photos are visible to everyone signed in; students' and parents' photos are not.
        $allowed = $me->id === $user->id || $me->isStaff() || $user->isStaff()
            || ($me->role === 'parent' && $me->children()->where('user_id', $user->id)->exists())
            || Conversation::whereHas('users', fn ($q) => $q->where('users.id', $me->id))->whereHas('users', fn ($q) => $q->where('users.id', $user->id))->exists();
        abort_unless($allowed, 404);
        abort_unless($user->avatar_path && Storage::disk('local')->exists($user->avatar_path), 404);

        return response()->file(Storage::disk('local')->path($user->avatar_path), ['Cache-Control' => 'private, max-age=600']);
    }
}
