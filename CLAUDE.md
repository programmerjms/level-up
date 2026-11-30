# Level Up (working name)

An AI mentor on WhatsApp that takes young South Africans from "no experience" to their first income: it discovers their skills, teaches through short low-data lessons, has them prove skills with real tasks, and builds a verified portfolio that replaces the CV. Later phases match proven users to paid micro-gigs, jobs and learnerships. Built in South Africa first, designed to expand to other emerging markets.

## Users

- Young people aged 18 to 30 (no under-18 users at launch). Mostly mobile, often on prepaid data, many with no formal work history.
- Later: small businesses posting micro-gigs, and companies looking for learnership or entry-level candidates.

## Phase 1 scope (MVP, target 6 to 8 weeks)

In scope:

- WhatsApp chat with the AI mentor, in English (other SA languages come later, so keep all user-facing text translatable).
- Onboarding: consent, name, age check (18+), location (city/area), language preference.
- Skill discovery conversation that produces a stored skill profile.
- One learning track: social media management for small businesses.
- Short lessons delivered in chat (text plus optional voice notes), each ending in a small practical task.
- Task submissions (text, image, link) with AI-assisted review and feedback.
- Portfolio: a simple public web page per user showing completed, reviewed tasks.
- Progress system: XP, levels, streaks.
- Basic admin dashboard: users, progress, submissions, flagged conversations.

Out of scope for Phase 1: business gig posting, payments and payouts, ratings from businesses, native mobile app, extra languages.

## Stack

- Backend: Laravel (latest stable), PHP 8.3+, MySQL.
- Hosting: DigitalOcean.
- WhatsApp: WhatsApp Business Platform. Provider still to decide (Meta Cloud API directly, Twilio, or 360dialog), so all messaging goes behind a `MessagingChannel` interface.
- AI: Claude API via a single `MentorService`. Model name and prompts come from config/env, never hard-coded in controllers.
- Queues: Laravel queues (Redis) for all AI calls and outbound messages, because webhooks must respond fast.
- Portfolio pages and admin: Blade, kept simple and mobile-first.

## Draft data model

- users: phone (unique), name, age_confirmed_at, consent_at, language, area, level, xp, streak_days, last_active_at
- messages: user_id, direction (in/out), type (text/audio/image), body, media_url, created_at
- skills / user_skills: skill name, source (discovered/proven), confidence
- tracks, lessons: ordered lessons per track
- lesson_progress: user_id, lesson_id, status, started_at, completed_at
- tasks: lesson_id, prompt, submission_type, rubric
- submissions: user_id, task_id, content, media_url, ai_score, ai_feedback, review_status, reviewed_at
- portfolio is derived from approved submissions (public slug per user)

## Key constraints

- WhatsApp rules: free-form replies only within 24 hours of the user's last message. Reminders and re-engagement outside that window need approved template messages, so design nudges around templates.
- Low data: keep messages short, compress images, avoid heavy media.
- POPIA: collect only what's needed, record consent, allow users to request deletion of their data, keep phone numbers out of public portfolio pages.
- 18+ only at launch: if a user says they're under 18, stop onboarding politely and don't store their details.
- Safety: the mentor stays on learning and earning. Flag conversations showing serious distress for admin attention and share appropriate SA helplines.
- The mentor is encouraging but honest: real feedback on submissions, no empty praise.

## Conventions

- Thin controllers; logic lives in services and jobs.
- Every external call (WhatsApp, Claude) is queued, retried and logged.
- Prompts live in `resources/prompts/` as versioned files.
- Feature tests for the webhook, onboarding flow and submission review.
- Secrets only in `.env`; never commit them.

## How the code is organised

- `routes/webhooks.php` → `WhatsAppWebhookController`: checks the signature, queues one job per message or receipt, returns 200.
- `app/Messaging/`: `MessagingChannel` interface, `Meta/MetaCloudChannel` (Meta Cloud API), `FakeChannel` (tests and local dev, `WHATSAPP_DRIVER=fake`).
- `app/Jobs/`: `ProcessInboundMessage` (dedupes by WhatsApp message id, stores, routes), `GenerateMentorReply`, `SendWhatsAppMessage` (enforces the 24-hour window), `RecordMessageStatus`.
- `app/Services/ConversationRouter`: decides what happens with each incoming message. Onboarding plugs in here.
- `app/Services/OutboundMessenger`: the only way to send to a user (records the message, queues delivery).
- `app/Services/Mentor/`: `MentorService` (all Claude calls; logs each to `ai_interactions` with prompt version and tokens), `LlmClient` seam over the Anthropic PHP SDK, `PromptRepository`.
- `config/mentor.php`: model, effort, prompt versions. `lang/en/mentor.php`: fixed user-facing text.
- Tests use `Tests\Support\FakeLlmClient` and sample Meta payloads in `Tests\Support\WhatsAppPayloads`.

## Current status

Week 1 (foundations) built: webhook, messaging interface with Meta Cloud API, message logging, queued sending with retries and the 24-hour window, MentorService with versioned prompts. Until onboarding (week 2) lands, every message goes straight to the mentor chat, so don't point real users at it yet. Validation interviews with young people and small businesses are running alongside the build.
