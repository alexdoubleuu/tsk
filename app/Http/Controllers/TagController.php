<?php

namespace App\Http\Controllers;

use App\Models\Tag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TagController extends Controller
{
    public function index(): View
    {
        return view('tags', ['tags' => Tag::orderBy('name')->get(), 'colors' => Tag::COLORS]);
    }

    public function store(Request $request): RedirectResponse
    {
        Tag::create($this->validateTag($request));

        return redirect()->route('tags.index')->with('status', 'Tag added.');
    }

    public function update(Request $request, Tag $tag): RedirectResponse
    {
        $tag->update($this->validateTag($request, $tag));

        return redirect()->route('tags.index')->with('status', 'Tag updated.');
    }

    public function destroy(Tag $tag): RedirectResponse
    {
        $tag->delete();

        return redirect()->route('tags.index')->with('status', 'Tag deleted. Your tasks were kept.');
    }

    private function validateTag(Request $request, ?Tag $tag = null): array
    {
        if (is_string($request->input('name'))) {
            $request->merge(['name' => trim($request->input('name'))]);
        }

        return $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('tags')->ignore($tag)],
            'color' => ['required', Rule::in(Tag::COLORS)],
        ]);
    }
}
