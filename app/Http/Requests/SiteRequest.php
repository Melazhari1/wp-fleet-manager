<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the routes check who owns the site
    }

    protected function prepareForValidation(): void
    {
        $paths = $this->input('check_paths');
        if (is_string($paths)) {
            $paths = array_values(array_unique(array_filter(array_map('trim', explode("\n", $paths)))));
            $this->merge(['check_paths' => $paths ?: ['/']]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:100',
            'url' => 'required|url:http,https|max:255',
            'ssh_host' => ['required', 'string', 'max:255', 'regex:/\A[A-Za-z0-9.:-]+\z/'],
            'ssh_port' => 'required|integer|between:1,65535',
            // Root would let one mistake here damage the whole server.
            'ssh_user' => ['required', 'string', 'max:64', 'regex:/\A[A-Za-z0-9_][A-Za-z0-9_.-]*\z/', 'not_in:root'],
            'wp_path' => ['required', 'string', 'max:255', 'regex:~\A/[^\r\n\0]+\z~', 'not_regex:~(^|/)\.\.(/|$)~'],
            'wp_binary' => ['required', 'string', 'max:255', 'regex:~\A(/[\w./-]+|[\w.][\w.-]*)\z~'],
            'check_paths' => 'required|array|max:10',
            'check_paths.*' => ['string', 'max:255', 'regex:~\A/[^\s\\\\]*\z~'],
            'expected_text' => 'nullable|string|max:255',
            'restore_database' => 'required|boolean',
        ];
    }

    public function messages(): array
    {
        return [
            'ssh_user.not_in' => 'Use a limited user, not root.',
            'wp_path.regex' => 'Write the full path, starting with /.',
            'check_paths.*.regex' => 'Each page must start with / and have no spaces.',
        ];
    }
}
