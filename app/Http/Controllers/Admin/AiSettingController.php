<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Ai\AiException;
use App\Services\Ai\AiGateway;
use App\Support\AiSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AiSettingController extends Controller
{
    private const TEXTS = ['ai_model', 'ai_base_url', 'ai_chat', 'ai_daily_limit', 'ai_notes'];

    public function edit(): Response
    {
        return Inertia::render('admin/AiSettings', [
            'settings' => ['ai_provider' => AiSettings::provider() ?? '', ...array_combine(self::TEXTS, array_map(AiSettings::read(...), self::TEXTS))],
            'claude_models' => AiSettings::CLAUDE_MODELS,
            'answers_today' => AiSettings::answersToday(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $provider = $request->input('ai_provider');
        // A key goes only to the service it was entered for.
        $isSame = $provider === AiSettings::provider()
            && ($provider !== 'openai' || $request->input('ai_base_url') === AiSettings::read('ai_base_url'));
        $data = $request->validate([
            'ai_provider' => ['nullable', Rule::in(['claude', 'openai'])],
            'ai_key' => [Rule::requiredIf(filled($provider) && ! $isSame), 'nullable', 'string', 'max:500', 'regex:/^[\x21-\x7E]+$/D'],
            'ai_model' => ['nullable', 'required_with:ai_provider', 'string', 'max:100', ...($provider === 'claude' ? [Rule::in(array_keys(AiSettings::CLAUDE_MODELS))] : [])],
            'ai_base_url' => ['nullable', 'required_if:ai_provider,openai', 'url:https', 'max:255'],
            'ai_chat' => ['required', Rule::in(['always', 'away', 'off'])],
            'ai_daily_limit' => ['required', 'integer', 'min:1', 'max:10000'],
            'ai_notes' => ['nullable', 'string', 'max:10000'],
        ], ['ai_key.required' => __('Enter the API key of this service.'), 'required_if' => __('Fill this in.'), 'required_with' => __('Fill this in.')]);

        $values = ['ai_provider' => $data['ai_provider'] ?? null];
        foreach (self::TEXTS as $key) {
            $values[$key] = isset($data[$key]) ? (string) $data[$key] : null;
        }
        if (blank($values['ai_provider'])) {
            $values['ai_key'] = null;
        } elseif (filled($data['ai_key'] ?? null)) {
            $values['ai_key'] = Crypt::encryptString($data['ai_key']);
        }
        Setting::write($values);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Settings saved.')]);

        return to_route('admin.ai-settings.edit');
    }

    /** One small question with what is saved. */
    public function test(AiGateway $ai): RedirectResponse
    {
        try {
            $ai->ask('This is a test of the connection. Answer with one short, friendly sentence.', [['role' => 'user', 'content' => 'Hello!']]);
            Inertia::flash('toast', ['type' => 'success', 'message' => __('It works: the AI answered.')]);
        } catch (AiException $e) {
            report($e);
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);
        }

        return to_route('admin.ai-settings.edit');
    }
}
