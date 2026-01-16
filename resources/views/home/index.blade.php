@extends('layout.layout')

@section('title', 'Chat Page')

@section('nav')
    @include('components.navbar')
@endsection

@section('content')
    <div class="flex flex-col h-[calc(100vh-120px)] max-w-4xl mx-auto bg-gray-50 rounded-xl shadow-sm overflow-hidden">
        <div id="chatMessages" class="flex-1 overflow-y-auto p-4 space-y-4">
            <div class="text-center text-gray-500 mt-6">
                Start Your Conversation with ChatBot Assistant...
            </div>
        </div>
        <div class="border-t border-gray-200 p-4 bg-white">
            <form id="chatForm" class="flex gap-2">
                <textarea id="userInput" placeholder="اكتب سؤالك هنا..."
                    class="flex-1 border border-gray-300 rounded-lg px-4 py-2.5 focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"
                    rows="1" required></textarea>
                <button type="submit"
                    class="bg-blue-600 text-white px-4 rounded-lg hover:bg-blue-700 transition self-end text-sm font-medium">
                    إرسال
                </button>
            </form>
        </div>
    </div>
@endsection
