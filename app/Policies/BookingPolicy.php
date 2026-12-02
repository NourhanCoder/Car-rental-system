<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\User;

class BookingPolicy
{
    /**
     * Create a new policy instance.
     */
    public function __construct()
    {
        //
    }

    public function pay(User $user, Booking $booking): bool
    {
        // (int) so the comparison does not depend on the number's type
        return (int) $user->id === (int) $booking->user_id;
    }
}
