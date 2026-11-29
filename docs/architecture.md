# Architecture

An overview of how FusterAI is put together: tech stack, background queues, real-time events and the main database tables.

---

## Tech Stack

| Layer | Technology |
|---|---|
| **Backend** | Laravel 12 + PHP 8.4 |
| **Frontend** | React 19 + Inertia.js |
| **UI** | shadcn/ui + Tailwind CSS v4 |
| **Rich text editor** | Tiptap 3 |
| **Database** | PostgreSQL 17 + pgvector (1536-dim embeddings) |
| **Cache / queue** | Redis 7 |
| **Queue monitor** | Laravel Horizon |
| **WebSockets** | Laravel Reverb (self-hosted) |
| **AI** | laravel/ai — Anthropic Claude, OpenAI, or OpenAI-compatible providers |
| **MCP** | Laravel MCP (Model Context Protocol server) |
| **Search** | Laravel Scout (MeiliSearch or database driver) |
| **Auth / OAuth** | Laravel Passport (OAuth 2.1) |
| **Permissions** | Spatie Laravel Permission |
| **Audit log** | Spatie Activity Log |
| **Storage** | Laravel Filesystem (local / S3-compatible) |
| **Testing** | Pest 4, PHPStan, Pint, ESLint, TypeScript |

---

## Code Layout

```
app/Domains/{AI,Automation,Channel,Conversation,Customer,Mailbox}/   Models and jobs per domain
app/Services/          Business logic (controllers stay thin)
app/Policies/          Authorization
app/Http/Requests/     Validation (Form Requests)
app/Ai/                AI agents and tools
app/Mcp/               MCP server and tools
Modules/               Optional modules (SLA, CSAT, routing, customer portal)
resources/js/Pages/    Inertia React pages
```

---

## Queue Worker Pools (Horizon)

| Pool | Queue | Workers | Purpose |
|---|---|---|---|
| `email-inbound` | email-inbound | 3–6 | IMAP fetch + inbound email processing |
| `email-outbound` | email-outbound | 5–10 | SMTP send, auto-replies, retry on failure |
| `ai` | ai | 4–8 | Reply suggestions, categorization, KB indexing |
| `notifications` | notifications | 2–4 | In-app + email notifications |
| `webhooks` | webhooks | 3–6 | Inbound webhook processing |
| `default` | default | 2–4 | General background jobs |

---

## AI Reply Suggestions

1. A customer message arrives → `GenerateReplySuggestionJob` is queued on the `ai` queue.
2. The job loads the 10 most recent messages in the conversation (internal notes are excluded).
3. The reply agent can call the `SearchKnowledgeBase` tool, which runs a pgvector similarity search over the workspace's knowledge base.
4. The draft is streamed to the agent's AI panel over Reverb and saved as an `AiSuggestion`.

See [AI Setup](ai-setup.md) for configuration.

---

## Real-time Events (Reverb WebSockets)

| Event | Trigger | Effect |
|---|---|---|
| `ConversationUpdated` | Status / assignment change | Refreshes list and conversation view |
| `NewThreadReceived` | New message arrives | Appends the message in real time |
| `AiSuggestionReady` | AI finishes generating | Populates the AI assist panel |
| `AgentTyping` | Agent opens the reply box | Shows the "X is viewing" collision indicator |
| `VisitorTyping` | Widget visitor types | Shows a typing indicator on the chat in the inbox |

---

## Main Database Tables

```
workspaces          — Tenant boundary; every record belongs to a workspace
users               — Agents (workspace_id, role)
mailboxes           — Email config (IMAP/SMTP credentials encrypted at rest)
customers           — Contact records
conversations       — Tickets with status, priority, AI fields
threads             — Messages, notes and activities
attachments         — File uploads
tags                — Workspace-scoped labels
canned_responses    — Saved reply templates
knowledge_bases     — Document collections
kb_documents        — Documents + pgvector embeddings (1536-dim)
automation_rules    — Trigger → condition → action
sla_policies        — SLA rules with pause/resume tracking (SlaManager module)
activity_log        — Audit trail
```
