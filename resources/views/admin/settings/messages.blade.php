@extends('admin.layouts.app')
@section('title', 'Bot Messages')
@section('page-title', 'Bot Messages')

@section('content')
<div class="max-w-2xl bg-white rounded-xl shadow p-6">
    <form action="{{ route('admin.settings.messages.update') }}" method="POST" class="space-y-6">
        @csrf

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Admin Message</label>
            <p class="text-xs text-gray-400 mb-2">Displayed to all users after joining. HTML supported (bold, code, etc.)</p>
            <textarea name="admin_message" rows="6"
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-purple-500 outline-none">{{ $adminMessage }}</textarea>
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Featured Content</label>
            <p class="text-xs text-gray-400 mb-2">Shown after admin message. HTML supported.</p>
            <textarea name="featured_content" rows="10"
                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-purple-500 outline-none">{{ $featuredContent }}</textarea>
        </div>

        <div class="border-t pt-5">
            <h4 class="text-sm font-semibold text-gray-700 mb-4">Welcome Sequence</h4>

            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Welcome Image URL <span class="text-gray-400 font-normal">(optional)</span></label>
                    <input type="url" name="welcome_image_url" value="{{ $welcomeImageUrl }}"
                        placeholder="https://example.com/banner.jpg"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 outline-none">
                    <p class="text-xs text-gray-400 mt-1">Leave blank to skip image. Must be a direct image link.</p>
                    @error('welcome_image_url')
                        <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Welcome Message</label>
                    <p class="text-xs text-gray-400 mb-2">Shown last in the welcome sequence (with image if set). HTML supported.</p>
                    <textarea name="welcome_message" rows="5"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-purple-500 outline-none">{{ $welcomeMessage }}</textarea>
                </div>
            </div>
        </div>

        <button type="submit" class="bg-purple-700 hover:bg-purple-800 text-white px-6 py-2.5 rounded-lg text-sm font-medium transition">
            Save Messages
        </button>
    </form>
</div>
@endsection
