# FusterAI — Open-Source, Self-Hosted AI Helpdesk

**FusterAI is a free, open-source helpdesk and ticketing system with AI built in.** Shared inboxes, live chat, WhatsApp, a customer portal, and AI reply drafts grounded in your own knowledge base — all self-hosted on your infrastructure. A self-hosted alternative to Zendesk, Freshdesk, Help Scout and Intercom, with no per-seat pricing.

<p>
  <a href="https://github.com/aiandautomations/fusterai/actions/workflows/ci.yml"><img src="https://github.com/aiandautomations/fusterai/actions/workflows/ci.yml/badge.svg" alt="CI status" /></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-22c55e" alt="MIT License" /></a>
  <img src="https://img.shields.io/badge/PHP-8.4%2B-777BB4?logo=php&logoColor=white" alt="PHP 8.4+" />
  <img src="https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white" alt="Laravel 12" />
  <img src="https://img.shields.io/badge/React-19-61DAFB?logo=react&logoColor=black" alt="React 19" />
</p>

<!-- TODO: add a hero screenshot or GIF of the inbox, e.g.
<p align="center"><img src="docs/images/inbox.png" alt="FusterAI helpdesk inbox with an AI reply suggestion" width="900" /></p>
-->

[![Open in GitHub Codespaces](https://github.com/codespaces/badge.svg)](https://codespaces.new/aiandautomations/fusterai)

**Contents:** [Why FusterAI](#why-fusterai) · [Features](#features) · [Quick start](#quick-start) · [First steps](#first-steps-after-install) · [AI](#ai-features) · [Channels](#channels) · [Modules](#modules) · [FAQ](#faq) · [Docs](#documentation) · [Contributing](#contributing)

---

## Why FusterAI

- **AI in the core, not a paid add-on.** Every new ticket gets an AI reply draft (using your knowledge base), automatic tags and priority, and a one-click summary.
- **Your data stays on your servers.** Conversations, attachments and knowledge base documents live in your own PostgreSQL database and storage. The only outbound calls go to the AI provider you configure — point it at a local [Ollama](https://ollama.com) model and nothing leaves your network.
- **Works with AI agents.** A built-in [MCP](https://modelcontextprotocol.io) server lets Claude Desktop, Cursor or your own agents read and update tickets.
- **No per-seat pricing.** MIT-licensed. Unlimited agents, mailboxes and conversations.
- **Modern stack.** Laravel 12, React 19, Inertia, Tailwind v4, real-time updates over WebSockets.

---

## Features

**Shared inbox**
- Multiple email mailboxes (IMAP in, SMTP out) with signatures and auto-replies
- Assign, tag, prioritise, snooze, merge, star, and bulk-edit conversations
- Rich-text replies, canned responses (`/` shortcut), internal notes and @mentions
- Send Later (scheduled replies), email open tracking, office hours with out-of-hours auto-reply
- Collision detection ("X is viewing"), typing indicators, sound and tab-title alerts
- Custom views, full-text search, spam blocking, keyboard shortcuts

**AI**
- Reply drafts streamed live into the conversation, grounded in your knowledge base (RAG with pgvector)
- Auto-categorisation (tags + priority) and conversation summaries
- Knowledge base from documents or imported URLs
- Anthropic Claude, OpenAI, or any OpenAI-compatible API (Ollama, OpenRouter, LM Studio)
- MCP server for external AI agents

**Channels**
- Email, embeddable live chat widget, WhatsApp Business (Cloud API), REST API, inbound webhooks
- Customer self-service portal with passwordless (magic link) login

**Team & operations**
- Roles (agent, manager, admin, super admin) and per-mailbox access
- Automation rules (trigger → condition → action)
- SLA policies, CSAT surveys, round-robin / least-loaded routing (optional modules)
- Reports: volume, agent performance, resolution time, channels
- Audit log of team activity (*Settings → Audit Log*)
- In-app notifications and daily email digests
- REST API with auto-generated OpenAPI docs at `/docs/api`
- Outgoing webhooks: signed, retried event notifications for Zapier, n8n, Make or your own systems

---

## Quick start

The fastest way to try FusterAI is **GitHub Codespaces** (nothing to install), or **Docker** on your own machine.

### Option 1 — GitHub Codespaces (zero install)

1. Click **[Open in GitHub Codespaces](https://codespaces.new/aiandautomations/fusterai)**.
2. Wait until the terminal shows **✓ FusterAI is ready!** (a few minutes on first build).
3. Open the forwarded port **8000** and log in with `admin@fusterai.com` / `password` (demo data is loaded automatically).

> To try AI features, add `ANTHROPIC_API_KEY` to your [Codespaces secrets](https://github.com/settings/codespaces) before creating the codespace.

### Option 2 — Docker (Laravel Sail)

**Requires:** [Docker Desktop](https://docs.docker.com/get-docker/), running. No local PHP, Node or PostgreSQL needed.

```bash
# 1. Clone
git clone https://github.com/aiandautomations/fusterai.git
cd fusterai
cp .env.example .env

# 2. Install PHP dependencies and generate the app key (throwaway container)
docker run --rm -u "$(id -u):$(id -g)" \
    -v "$(pwd):/var/www/html" -w /var/www/html \
    laravelsail/php84-composer:latest \
    sh -c "composer install --ignore-platform-reqs && php artisan key:generate"

# 3. Start everything (PostgreSQL + pgvector, Redis, MeiliSearch, Mailpit)
./vendor/bin/sail up -d --build
```

The first boot takes a few minutes: the container runs migrations and builds the frontend. Follow it with `./vendor/bin/sail logs laravel.test -f`.

```bash
# 4. Create your workspace and admin account
./vendor/bin/sail artisan fusterai:install

# …or load demo data instead (login: admin@fusterai.com / password)
./vendor/bin/sail artisan fusterai:install --demo
```

Open **http://localhost:8000**.

| Service | URL |
|---|---|
| FusterAI | http://localhost:8000 |
| Horizon (queue monitor) | http://localhost:8000/horizon |
| API docs | http://localhost:8000/docs/api |
| Mailpit (catches outgoing email) | http://localhost:8025 |

<details>
<summary><strong>Option 3 — Manual installation (PHP, PostgreSQL, Redis on your machine)</strong></summary>

**Requires:** PHP 8.4+ (extensions: `pdo_pgsql`, `redis`, `pcntl`, `bcmath`, `gd`, `xml`, `sockets`, `zip`, `curl`, `mbstring`), PostgreSQL 15+ with [pgvector](https://github.com/pgvector/pgvector), Redis 7+, Node.js 20+, Composer 2.

```bash
git clone https://github.com/aiandautomations/fusterai.git
cd fusterai
composer install && npm install
cp .env.example .env
php artisan key:generate

# Create the database and enable pgvector
psql -U postgres -c "CREATE DATABASE fusterai;"
psql -U postgres -d fusterai -c "CREATE EXTENSION vector;"

# Migrations, OAuth keys, storage link and your admin account
php artisan fusterai:install

npm run build
composer run dev   # starts the web server, Horizon, Reverb, scheduler and Vite together
```

Step-by-step details: [docs/installation.md](docs/installation.md).

</details>

> Going to production? See the [deployment guide](docs/deployment.md) — it covers the production checklist, reverse proxy for WebSockets, and upgrades.

---

## First steps after install

1. **Connect a mailbox** — *Inbox → Mailboxes → New Mailbox* with your IMAP/SMTP details. Email is fetched every minute by the scheduler (already running in Docker and Codespaces).
2. **Turn on AI (optional)** — add your API key under *AI → AI Config*, or set `ANTHROPIC_API_KEY` in `.env`. Without a key, everything except AI works normally.
3. **Add knowledge** — under *AI → Knowledge Base*, create a knowledge base and add your docs or FAQ pages so AI drafts can cite them.
4. **Invite your team** — *Settings → Team*.
5. **Add live chat to your site** — *Customization → Live Chat Widget* gives you a ready-to-paste embed snippet.

More in the [Getting Started guide](docs/getting-started.md).

---

## AI features

When a customer writes in, FusterAI queues background jobs that:

1. **Draft a reply** — the AI reads the latest messages in the conversation, searches your knowledge base when relevant, and streams a draft into the agent's AI panel.
2. **Categorise** — sets tags and priority.
3. **Summarise** — on demand, a short summary of the whole thread.

Configure your provider in **AI → AI Config** or `.env`:

```env
ANTHROPIC_API_KEY=sk-ant-...                       # Anthropic Claude
# OPENAI_API_KEY=sk-...                            # OpenAI
# OPENAI_COMPATIBLE_BASE_URL=http://localhost:11434/v1   # Ollama or any OpenAI-compatible API
```

### MCP server

Let Claude Code, Cursor, Claude Desktop or your own agents read and update tickets. Tools: `get_conversation`, `search_conversations`, `get_customer_history`, `create_note`, `update_conversation`.

Create a key in *Settings → API Keys*, then add the server — for example in Claude Code:

```bash
claude mcp add --transport http fusterai http://localhost:8000/mcp/helpdesk \
  --header "Authorization: Bearer <your-api-key>"
```

Clients that support MCP OAuth can connect with just the URL and sign in through the browser. Cursor config and full guide: [docs/ai-setup.md](docs/ai-setup.md#mcp-server-model-context-protocol).

---

## Channels

| Channel | How to set it up |
|---|---|
| **Email** | *Inbox → Mailboxes*. IMAP fetch, per-mailbox SMTP, replies threaded by `In-Reply-To`. |
| **Live chat** | Copy the snippet from *Customization → Live Chat Widget* into your website. |
| **WhatsApp** | Create a mailbox with channel type *WhatsApp*, add your Meta Cloud API credentials, and register the webhook URL shown in settings with Meta. |
| **Customer portal** | Enable the *CustomerPortal* module in *Settings → Modules*. Customers sign in by magic link at `/portal/{workspace-slug}`. |
| **REST API** | Create a key in *Settings → API Keys*, then call `/api/conversations` with `Authorization: Bearer <key>`. Interactive docs at `/docs/api`. |
| **Inbound webhooks** | `POST /api/webhooks/inbound/{token}` using the mailbox webhook token shown in settings. |
| **Outgoing webhooks** | *Settings → Webhooks*. Get conversation and message events sent to your URL, signed with HMAC-SHA256. See [docs/webhooks.md](docs/webhooks.md). |

---

## Modules

Extend FusterAI without forking it. Modules live in `Modules/` and can listen to events, change AI prompts, add routes, and render React components in UI slots.

```php
Hooks::addAction('conversation.created', function (Conversation $conversation) {
    // notify Slack, call an external API, …
});

Hooks::addFilter('ai.system_prompt', function (string $prompt, Conversation $conversation) {
    return $prompt."\n\nAlways respond in the customer's language.";
});
```

Included modules: **SlaManager**, **SatisfactionSurvey** (CSAT), **ConversationRouting**, **CustomerPortal**. Enable them in *Settings → Modules*. Build your own: [docs/modules.md](docs/modules.md).

---

## FAQ

**Is FusterAI free?**
Yes. It is open source under the MIT license, with no per-seat or per-ticket fees. You only pay for your own hosting and, if you use it, your AI provider.

**Can I use it without AI?**
Yes. Leave the API key empty and AI features stay off; the rest of the helpdesk works fully.

**Does my customer data leave my server?**
Only the conversation context sent to the AI provider you choose. Use a local model through Ollama to keep everything on your network.

**Which AI models are supported?**
Anthropic Claude, OpenAI, and any OpenAI-compatible API, including Ollama, OpenRouter and LM Studio.

**Can I migrate from FreeScout, Zendesk or Help Scout?**
There is no one-click importer yet. You can import conversations through the REST API.

**What does it run on?**
PHP 8.4+, PostgreSQL with pgvector, and Redis. MeiliSearch is optional (search falls back to the database). Docker setup is included.

---

## Documentation

| Guide | What's inside |
|---|---|
| [Installation](docs/installation.md) | Docker and manual setup, troubleshooting |
| [Getting Started](docs/getting-started.md) | First mailbox, team, conversations, live chat |
| [Configuration](docs/configuration.md) | Every environment variable |
| [AI Setup](docs/ai-setup.md) | Providers, knowledge base, MCP server, costs |
| [Deployment](docs/deployment.md) | Production checklist, reverse proxy, upgrading |
| [Architecture](docs/architecture.md) | Queues, real-time events, data model |
| [Module Development](docs/modules.md) | Hooks, filters, UI slots, example modules |
| [Webhooks](docs/webhooks.md) | Outgoing events, payloads, verifying signatures |

---

## Roadmap

- [ ] Slack channel
- [ ] SMS via Twilio
- [ ] Multi-language interface (i18n)
- [ ] Two-factor authentication (TOTP)

Have an idea? [Open an issue](https://github.com/aiandautomations/fusterai/issues).

---

## Contributing

Contributions are welcome — bug reports, docs, and pull requests. See [CONTRIBUTING.md](CONTRIBUTING.md) for the development setup and checks. To report a security issue, see [SECURITY.md](SECURITY.md).

## License

FusterAI is open-source software licensed under the [MIT License](LICENSE).

Built with [Laravel](https://laravel.com), [Inertia.js](https://inertiajs.com), [React](https://react.dev), [shadcn/ui](https://ui.shadcn.com), [Tiptap](https://tiptap.dev), [pgvector](https://github.com/pgvector/pgvector), [MeiliSearch](https://meilisearch.com), [Laravel Horizon](https://laravel.com/docs/horizon) and [Laravel Reverb](https://laravel.com/docs/reverb).

If FusterAI helps your team, please ⭐ the repo — it helps others find it.
