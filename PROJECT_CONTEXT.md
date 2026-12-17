# Pulse: project context

> Paste this file at the start of a new chat with Claude, plus the files relevant to the current step.
> Update the "Status" and "Decisions" sections at the end of every step.

## About the developer
- Learning PHP and Laravel, wants explanations that are easy to follow, with small code examples.
- Already comfortable with: Eloquent relationships, middleware, form requests, API resources, policies basics.
- Previous project: a school management system (Livewire 4 + service layer). Same style here.
- Prefers being corrected plainly when Claude is wrong. Do not assume; verify package and version facts.

## What Pulse is
A simple blog API with a responsive web app on top.
- API first (so a mobile app can consume it later), Sanctum tokens.
- Web app: Livewire 4 **multi-file components** + Blade, calling the **services directly** (not the API over HTTP).
- Repo: github.com/fomongole/Pulse-Blog

## Stack
- PHP 8.5, Laravel 13, Sanctum 4, Livewire 4, Pest 4, Tailwind 4 + Vite (from the skeleton)
- MySQL 8.4 in Docker (compose file in project root). The app runs on the host with `php artisan serve`.
- `giggsey/libphonenumber-for-php-lite` for phone normalization

## Environment
- Docker MySQL: host port **3309**, database `pulse`, user `pulse`, password `pulse-local`
- Test database `pulse_testing`, created by `docker/mysql/init/01-testing-db.sql` (runs only when the volume is first created; reset with `docker compose down -v && docker compose up -d`)
- `phpunit.xml` sets `DB_CONNECTION=mysql`, `DB_DATABASE=pulse_testing`
- `.env`: `DEFAULT_PHONE_REGION=UG`, `MEDIA_DISK=public` (optional), `APP_URL=http://127.0.0.1:8000`
- `config/pulse.php`: `default_phone_region`, `media_disk` (all image code reads `config('pulse.media_disk')`)
- `php artisan storage:link` has been run

## Architecture

```
FormRequest -> DTO (readonly) -> Controller / Livewire component -> Service -> Eloquent -> MySQL
```

| Layer | Does | Does not |
|---|---|---|
| FormRequest | Validates input shape, normalizes in `prepareForValidation` | Business rules |
| DTO (`final readonly`) | Carries validated data into services | Any logic (except cleanup in `fromArray`) |
| Controller / Livewire component | Calls the service, returns a resource or UI state | Queries, business rules |
| Service | Business rules, transactions, file handling, throws `ValidationException` | Knows nothing about HTTP or Livewire |
| Policy | "Is this user allowed?" | Anything else |
| API Resource | Shapes JSON | Logic |

**Deliberately not used** (avoid over-engineering): repository layer, Action classes, an interface per service, CQRS, domain layer, observers (so far).

### Code conventions
- Modern PHP: `final` classes, `readonly` DTOs, constructor promotion, return types everywhere, typed properties, first-class enums when needed.
- Models use attributes: `#[Fillable([...])]`, `#[Hidden([...])]`, and a `casts()` method.
- Controllers extend `App\Http\Controllers\Controller` (the empty base class; do not delete it).
- Controllers are 2 to 4 lines per method: take request, call service, return resource.
- Services are injected through constructors (service container). Services can inject other services.
- DTO `fromArray()` only when it transforms data (`RegisterData` has one; `LoginData` does not).
- Authorization on API routes via `->middleware('can:action,param')` + policy; never inside controllers.
- Resources: `AccountResource` = the user's own private data (email, phone). `ProfileResource` = public data only (never email or phone). Use `whenLoaded()`.
- Eager loading: callers decide (`load()`, `loadMissing()`, `with()`); resources never trigger hidden queries.
- Normalize before validating so `unique` rules compare like with like.

### Folder layout
```
app/
  DTOs/                 RegisterData, LoginData, UpdateProfileData
  Http/Controllers/Api/V1/   AuthController, ProfileController
  Http/Requests/Api/V1/      RegisterRequest, LoginRequest, UpdateProfileRequest, UpdateAvatarRequest
  Http/Resources/            AccountResource, ProfileResource
  Models/               User, Profile
  Policies/             ProfilePolicy
  Providers/AppServiceProvider.php   (defines the "login" rate limiter)
  Services/             AuthService, ProfileService
  Support/Phone.php     static helper, normalizes to E.164
  Livewire/Concerns/    (reserved for shared traits, Step 7)
resources/views/pages/  (Livewire 4 multi-file components, Step 7)
routes/api.php  routes/web.php
tests/Feature/Api/V1/   AuthTest.php, ProfileTest.php
```

## Livewire 4 conventions (for Step 7)
- Multi-file component = folder `resources/views/pages/⚡name/` containing `name.php` (class) and `name.blade.php` (markup).
- The PHP file uses an anonymous class: `new #[Layout('layouts.app')] class extends Component { ... };`
- Routes: `Route::livewire('/path', 'pages::⚡name')->name('...')`
- Pass view data with `$this->view([...])` in `render()`, or `#[Computed]` properties (read as `$this->name`).
- Components call services via method injection (`public function save(PostService $service)`).
- Public properties and methods can be tampered with from the browser: use `#[Locked]` on IDs and re-check authorization inside every action.

## API (all under /api/v1, JSON always)

Public:
- `GET  /ping`
- `POST /auth/register`  (throttle 10/min)
- `POST /auth/login`  (throttle named `login`: 5/min per login+IP, 20/min per IP)

Authenticated (`auth:sanctum`):
- `POST /auth/logout`, `GET /me`
- `GET  /profiles/{profile:username}`
- `PUT  /profiles/{profile:username}`  (owner only; username + bio, send both fields)
- `POST /profiles/{profile:username}/avatar`  (owner only; multipart, POST because PHP ignores files on PUT)
- `DELETE /profiles/{profile:username}/avatar`  (owner only)

## Data model

Built:
- `users`: name, email (nullable unique), phone (nullable unique, E.164), password (hashed cast), at least one of email/phone required (enforced in request + DTO)
- `profiles`: user_id (unique FK, cascade), username (unique, 30, `[a-z0-9_]`), bio (160, nullable), avatar_path (nullable). Accessor `avatar_url`.

Planned:
- `posts`: user_id, body (nullable), soft deletes
- `post_images`: post_id, path, caption (nullable), position. Max 4 per post (enforced in service).
- `comments`: post_id, user_id, body, `parent_id` (thread root, null if top-level), `reply_to_comment_id` (exact comment answered), soft deletes
- `post_likes`: post_id, user_id, unique pair

## Business rules (decided)
- Registration: name, password (confirmed), and an email or a phone. Login: one `login` field (email or phone). Same generic error for unknown account and wrong password.
- Registration creates the user AND profile in one DB transaction (`AuthService` -> `ProfileService::createFor`). Username is generated (`amina_nakato_4821`), user can change it later.
- Post: optional body plus 0 to 4 images, each with an optional caption; needs a body or at least one image.
- Comments form **threads**. The client only sends "I'm replying to comment X"; the **service** sets `parent_id` to X's thread root and `reply_to_comment_id` to X. UI shows "replying to @name".
  - Deleting a top-level comment deletes its whole thread. Deleting a reply deletes only that reply (answers to it stay, shown as "replying to a deleted comment").
- Likes: users can like and unlike any post, via idempotent `PUT /posts/{post}/like` and `DELETE /posts/{post}/like`. Responses include `liked_by_me` and `likes_count`.
- Permissions: any logged-in user can read, post, comment, like. Owners edit/delete their own posts, comments, profile. A post owner can also delete any comment on their post.
- API auth = Sanctum bearer tokens. Web app auth = session guard (same `AuthService::authenticate`).

## Testing conventions
- Pest, files in `tests/Feature/Api/V1/`. `tests/Pest.php` extends `Tests\TestCase` and uses `RefreshDatabase` for the Feature folder.
- Authenticate with `Sanctum::actingAs($user)`. Images with `Storage::fake('public')` + `UploadedFile::fake()->image(...)`.
- `UserFactory::configure()` creates a profile for every factory user (mirrors the real rule).
- Run: `php artisan test --compact`. Currently 35 tests passing.
- Every step ships with tests (happy path, validation, authorization, edge cases).

## Gotchas already hit
- There is no `pest:install` in Pest 4; use `./vendor/bin/pest --init`. Remove the generated ExampleTests.
- Missing `use` imports for `RateLimiter`, `Limit`, `Request`, `Str` in `AppServiceProvider` caused "Class not found".
- A named rate limiter (`throttle:login`) must be defined in `AppServiceProvider::boot()`, or every request to that route returns 500.
- MySQL init scripts only run when the data volume is first created.
- `git add . && git commit ... && git push` (use `&&`, not a single `&`).
- `APP_DEBUG=true` makes JSON errors very long (stack traces); keep it false outside local development.

## Status
- [x] Step 0: setup (Docker MySQL, Sanctum, Livewire, Pest, JSON errors, v1 prefix)
- [x] Step 1: auth (register, login by email or phone, logout, /me)
- [x] Step 2: profiles (generated username, update, avatar upload/remove, ProfilePolicy)
- [ ] Step 3: posts + images (max 4, captions, PostPolicy, paginated feed via a query scope with eager loading, file cleanup on delete)
- [ ] Step 4: comments + threaded replies (CommentPolicy, counts)
- [ ] Step 5: likes
- [ ] Step 6: API polish (consistent responses, cursor pagination, N+1 checks, CORS restriction in config/cors.php, API docs, endpoint tests)
- [ ] Step 7: Livewire 4 web app (layout, login/register, feed, post detail, create/edit post with upload, comments, likes, profile page)

## Open decisions
- Profile creation lives in the service. An observer on `User` is the alternative (guarantees a profile for every Eloquent create, removes the factory hook). Revisit if desired.
- Controllers call `load('user')` on returned models. For feeds (Step 3) eager loading goes into a query scope instead.
- No email/phone verification yet (would need OTP/SMS or email links).
- Avatar images are not resized. Thumbnail generation is a candidate for a queued job later.
- Reserved-username deny-list not implemented.