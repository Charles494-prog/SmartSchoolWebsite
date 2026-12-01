<?php

namespace App\Http\Controllers;

use App\Support\Onboarding;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** First-login checklist and the language switch: both are the signed-in person's own preferences. */
class OnboardingController extends Controller
{
    /** Open a checklist item: marks it done, then goes to the page. */
    public function go(Request $request, string $item)
    {
        Onboarding::markDone($request->user(), $item);
        if (Onboarding::items($request->user())[$item]['inline']) {
            return redirect()->back(); // done in place (e.g. language), nothing to open
        }

        return redirect()->to(Onboarding::items($request->user())[$item]['url']);
    }

    public function done(Request $request, string $item)
    {
        Onboarding::markDone($request->user(), $item);

        return back();
    }

    public function dismiss(Request $request)
    {
        Onboarding::dismiss($request->user());

        return back()->with('ok', __('onboarding.dismissed'));
    }

    public function locale(Request $request)
    {
        $d = $request->validate(['locale' => ['required', Rule::in(array_keys(config('smartschool.locales')))]]);
        $u = $request->user();
        $prefs = $u->preferences ?? [];
        $prefs['locale'] = $d['locale'];
        $u->update(['preferences' => $prefs]);
        if (array_key_exists('language', Onboarding::items($u))) {
            Onboarding::markDone($u->fresh(), 'language'); // picking a language anywhere ticks the checklist item
        }
        app()->setLocale($d['locale']);

        return back()->with('ok', __('nav.ui.language_saved'));
    }
}
