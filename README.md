# Car Rental System

A car rental website and REST API built with **Laravel 12** and **Livewire**.
Customers browse cars, pick rental dates on an availability calendar, and pay by card with **Paymob**.
Everything is managed from an admin dashboard, and the same booking and payment flow is available through a token-based API.

## Features

**Website**
- Car listings with live category filtering (Livewire) and pagination
- Car details page with a booking calendar: already booked days are disabled, and the drop-off calendar is limited by the chosen pick-up date and the next booked period
- Booking with the price calculated on the server (days × daily price, discount price when it is lower)
- Card payment through a Paymob iframe, with a "Try again" link after a failed payment
- Unpaid bookings are cancelled automatically after 15 minutes, which releases the car for other customers
- Profile page, testimonials, contact form, and a chatbot widget (Groq)

**Admin dashboard**
- Manage users, categories, cars, testimonials, and contact messages
- The cars table shows the status of each car: Available, Rented now (computed from confirmed bookings), or Maintenance
- Deleting is guarded: a category with cars, or a car with bookings, cannot be deleted
- An admin cannot remove his own admin role or deactivate himself

**REST API (Laravel Sanctum)**
- Register, login, logout, profile
- Cars list and details (with booked dates), bookings, and starting a payment
- Contact form and chatbot endpoints
- One response shape for success and errors, rate limits on public routes, and expiring tokens

## Tech stack

| Area | Technology |
|---|---|
| Backend | PHP 8.2+, Laravel 12 |
| Interactive UI | Livewire 4, Alpine.js |
| API authentication | Laravel Sanctum |
| Website authentication | Laravel Breeze |
| Database | MySQL / MariaDB |
| Payments | Paymob (card, iframe) |
| Chatbot | Groq API |
| Frontend build | Vite, Tailwind CSS (auth and profile pages), Bootstrap-based templates (website and admin), Flatpickr |

## Screenshots

> Images are stored in `docs/screenshots/`.

| Home | Car listing with filters |
|---|---|
| ![Home](docs/screenshots/home.png) | ![Listing](docs/screenshots/listing.png) |

| Booking calendar | Paymob payment |
|---|---|
| ![Booking calendar](docs/screenshots/booking-calendar.png) | ![Payment](docs/screenshots/payment.png) |

| Chatbot | Admin: cars |
|---|---|
| ![Chatbot](docs/screenshots/chatbot.png) | ![Admin cars](docs/screenshots/admin-cars.png) |

| Admin: messages | API (Postman) |
|---|---|
| ![Admin messages](docs/screenshots/admin-messages.png) | ![API](docs/screenshots/api.png) |

## Getting started

### Requirements
- PHP 8.2 or newer, and Composer
- MySQL or MariaDB (for example the one that comes with XAMPP)
- Node.js 20.19+ and npm (needed by Vite 7)

### Installation

```bash
git clone https://github.com/NourhanCoder/Car-rental-system.git
cd car-rental-system

composer install
npm install
npm run build

cp .env.example .env
php artisan key:generate
```

Create an empty database named `car_rental_system`, then check the `DB_*` values in `.env`
(the defaults match a local XAMPP: user `root`, empty password).

```bash
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

Open http://127.0.0.1:8000

`php artisan storage:link` is required: car and profile images are served from `storage/app/public`.

### The scheduler

Unpaid bookings are cancelled by the `bookings:cancel-expired` command, which the scheduler runs every minute.
Without the scheduler, an unpaid booking keeps the car blocked.

```bash
# local development: keep this running in a second terminal
php artisan schedule:work
```

On a server, add one cron entry instead:

```
* * * * * cd /path/to/project && php artisan schedule:run >> /dev/null 2>&1
```

### Demo accounts

The seeder creates two users. These are demo credentials only: change them before any real deployment.

| Role | Email | Password |
|---|---|---|
| Admin | admin@carrental.com | password123 |
| Customer | user@carrental.com | password123 |

The seeder does **not** create categories or cars. Log in as admin and add them from
`/admin/categories` and `/admin/cars`.

The demo customer has no phone number. A phone number and a name are required before paying,
so the customer is redirected to the profile page to complete them.

## Environment variables

Copy `.env.example` to `.env`. The project-specific variables are:

| Variable | Description |
|---|---|
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | MySQL connection |
| `PAYMOB_BASE_URL` | Paymob API base URL (default `https://accept.paymob.com/api`) |
| `PAYMOB_API_KEY` | Paymob API key |
| `PAYMOB_INTEGRATION_ID` | Id of the card integration |
| `PAYMOB_IFRAME_ID` | Id of the payment iframe |
| `PAYMOB_HMAC_SECRET` | Secret used to verify that a payment callback really comes from Paymob |
| `USD_TO_EGP_RATE` | Car prices are in USD, Paymob charges EGP at this fixed rate (default `50`) |
| `GROQ_API_KEY` | API key for the chatbot |
| `SANCTUM_TOKEN_EXPIRATION` | API token lifetime in minutes (default `10080`, one week) |
| `APP_DEBUG` | Keep it `false` in production: with it enabled, error responses include file paths |
| `MAIL_MAILER` | `log` by default, so emails (like the welcome message) are written to `storage/logs` |

Never commit `.env`. It is listed in `.gitignore`.

## Payments with Paymob

Create a Paymob account and a card integration, then fill the `PAYMOB_*` variables.
In the Paymob dashboard, set the integration's **transaction response callback** to:

- Website: `http://127.0.0.1:8000/payment/callback` (use your real domain in production)
- API clients: `/api/payments/paymob/callback`

Use the test cards from Paymob's documentation. Never use a real card in test mode.

### Payment flow

1. The customer creates a booking. Its status is `pending` and the car is blocked for those dates.
2. The customer opens checkout. The app registers an order at Paymob, saves its id on the booking, and shows the Paymob iframe.
3. Paymob redirects the customer back with the result in the query string.
4. The callback is handled in one place (`PaymentService`), inside a database transaction with a row lock:
   - the HMAC signature is verified (`hash_equals`); an empty secret is rejected
   - the booking is found by the **signed** Paymob order id, not by a value that could be edited in the URL
   - a repeated callback returns the first result and records nothing twice
   - the paid amount must match the booking total
   - a successful payment confirms the booking **only if it is still pending**
5. A failed payment is recorded and the booking stays pending, so the customer can try again until it expires.

A successful payment that arrives after the booking was cancelled is recorded and written to the log
for a manual review. The customer is told that the payment was received but the booking could not be confirmed.

## REST API

Base URL: `/api`. Responses always use the same shape:

```json
{
  "status": "success",
  "message": "Logged in successfully.",
  "data": { "user": { "id": 2, "full_name": "John Doe", "role": "user" }, "access_token": "...", "token_type": "Bearer" },
  "errors": null
}
```
A Postman collection is available at `Car-rental-system.postman_collection.json`.

Protected routes need the header `Authorization: Bearer <token>`.

| Method | Endpoint | Auth | Description |
|---|---|---|---|
| POST | `/register` | – | Create an account and get a token (5 requests per minute) |
| POST | `/login` | – | Log in and get a token (5 requests per minute) |
| GET | `/home` | – | Featured cars and latest testimonials |
| GET | `/cars` | – | Active cars, 6 per page. Filter with `category_ids[]=1&category_ids[]=2` |
| GET | `/cars/{car}` | – | Car details and its booked dates |
| POST | `/contact` | – | Send a contact message (5 per minute) |
| POST | `/chatbot/message` | – | Ask the chatbot, body `{"message": "..."}` (10 per minute) |
| GET, POST | `/payments/paymob/callback` | – | Paymob result callback |
| GET | `/user` | Bearer | Current user |
| POST | `/logout` | Bearer | Revoke the current token |
| POST | `/bookings` | Bearer | Create a booking: `car_id`, `pick_up_date`, `drop_off_date` |
| POST | `/bookings/{booking}/pay` | Bearer | Start the payment and get the iframe URL |

Validation errors return `422` with the field messages under `errors`.
Inactive users get `403`, and too many requests get `429`.

## Project structure

```
app/
├── Console/Commands/   bookings:cancel-expired
├── Enums/              BookingStatus, CarStatus, PaymentStatus
├── Exceptions/         CarNotAvailableException, DeletionNotAllowedException, PaymentCallbackException
├── Http/
│   ├── Controllers/    website, Admin/, Api/
│   ├── Middleware/     AdminMiddleware, EnsureUserIsActive
│   ├── Requests/       form validation (website, Admin/, Api/)
│   └── Resources/Api/  JSON resources (car, user, testimonial)
├── Livewire/           car listing filter, chatbot widget
├── Models/
├── Policies/           BookingPolicy
└── Services/           BookingService, PaymentService, PaymobService, CarService, ...
```

## Design notes

- **Thin controllers.** Business rules live in services, validation in form requests, and API output in resources.
- **No double booking.** Creating a booking runs in a transaction that locks the car row, then checks the dates for conflicts.
- **The server owns the rules.** Prices are calculated on the server, the calendar is only a convenience, and the server re-checks dates, car availability, ownership and payment amounts.
- **Rules written once.** Who may pay a booking (`BookingPolicy`), which bookings can be paid (`Booking::isPayable()`), and which payments succeeded (`PaymentStatus`) are shared by the website and the API.
- **Safe errors.** Expected problems use dedicated exceptions with clear messages. Anything unexpected is written to the log, and API clients receive a generic message.
- **Hardening.** Rate limits on public API routes and on the website chatbot, expiring API tokens, inactive users blocked on the website and the API, and JSON errors for every `api/*` route.

## Known limitations

- Only the redirect callback is handled. If the customer closes the browser before returning to the site,
  the booking stays pending until it expires. Paymob's server-to-server notification is not handled yet.
- No refund flow or admin page for late payments: they are only recorded and logged.
- The payment link is valid for one hour, while an unpaid booking expires after 15 minutes.
- Car prices are in USD and charged in EGP at a fixed rate set in `.env`.
- "Rented now" uses the application timezone.
- Empty categories and cars without bookings are deleted permanently (soft deletes could be added).
- The create and edit user forms in the admin handle `role` and `is_admin` differently.
- Small leftovers: the iframe URL is built in two places in `PaymobService`, and `getPaginatedCars` looks unused.

## About

A personal project built for learning and portfolio purposes.
