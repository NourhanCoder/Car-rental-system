<?php

namespace App\Livewire;

use Livewire\Component;
use App\Services\ChatbotService;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Auth;

class Chatbot extends Component
{
    // Toggle state for opening/closing chat window
    public bool $isOpen = false;

    // Connect the input field to the user's message
    public string $userMessage = '';

    // Array storing active conversation history
    public array $messages = [];

    /**
     * Fetch message history from session or set default welcome message
     */
    public function mount(): void
    {

        $this->messages = session()->get('chatbot_messages', [
            [
                'sender' => 'bot',
                'text' => 'Hello! Welcome to CarRental. How can I assist you today?'

            ]

        ]);
    }

    /**
     * Toggle visibility of the chat window.
     */
    public function toggleChat(): void
    {
        $this->isOpen = !$this->isOpen;
    }


    /**
     * Handle sending user message and retrieving AI response.
     */
    public function sendMessage(ChatbotService $chatbotService): void
    {
        // Ignore empty or whitespace-only messages
        if (trim($this->userMessage) === '') {
            return;
        }

        // The same limit as the API (1000 characters)
        $this->validate(['userMessage' => ['max:1000']]);

        // At most 10 messages per minute for each user (or each visitor's IP)
        $key = 'chatbot:' . (Auth::id() ?? request()->ip());

        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->addError('userMessage', 'You are sending messages too fast. Please wait a moment.');
            return;
        }

        RateLimiter::hit($key, 60);

        // 1. Add the user's message
        $this->messages[] = [
            'sender' => 'user',
            'text' => $this->userMessage
        ];

        $prompt = $this->userMessage;
        $this->userMessage = ''; // Clear input field

        // 2. Get AI response from ChatbotService
        $aiResponse = $chatbotService->askAi($prompt);

        // 3. Add the bot response to local state
        $this->messages[] = [
            'sender' => 'bot',
            'text' => $aiResponse
        ];

        // Keep only the last 50 messages so the session and the page do not grow forever
        $this->messages = array_slice($this->messages, -50);

        // 4. Save updated conversation to session
        session()->put('chatbot_messages', $this->messages);
    }

    /**
     * Render the Livewire component view.
     */
    public function render()
    {
        return view('livewire.chatbot');
    }
}
