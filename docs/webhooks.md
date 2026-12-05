# Outgoing Webhooks

FusterAI can send an HTTP `POST` to your URL when something happens in a conversation. Use it to connect Zapier, n8n, Make, a CRM, or your own code.

Admins manage webhooks in **Settings → Webhooks**.

## Events

| Event | Sent when |
|---|---|
| `conversation.created` | A conversation is created on any channel (email, chat, WhatsApp, portal, API, agent) |
| `conversation.status_changed` | The status changes (open, pending, closed, spam). Includes `previous_status` |
| `conversation.assigned` | The conversation is assigned or unassigned. Includes `previous_assignee_id` |
| `message.received` | A customer sends a message |
| `reply.created` | An agent writes a reply. A scheduled reply (Send Later) is sent when it actually goes out; a cancelled one is never sent |
| `ping` | You click **Test** in settings (works while the webhook is disabled) |

Internal notes and activity entries are not sent.

## Request

```http
POST /your/endpoint HTTP/1.1
Content-Type: application/json
User-Agent: FusterAI-Webhooks/1.0
X-FusterAI-Event: message.received
X-FusterAI-Delivery: 0193a7e2-5b1c-7c1e-9f0a-2d4b8c6e1f3a
X-FusterAI-Timestamp: 1764950400
X-FusterAI-Signature: sha256=5d41402abc4b2a76b9719d911017c592...
```

```json
{
  "id": "0193a7e2-5b1c-7c1e-9f0a-2d4b8c6e1f3a",
  "event": "message.received",
  "created_at": "2026-12-05T10:00:00+00:00",
  "data": {
    "conversation": {
      "id": 42,
      "subject": "Refund request",
      "status": "open",
      "priority": "normal",
      "channel": "email",
      "mailbox_id": 3,
      "customer": { "id": 7, "name": "Jane Doe", "email": "jane@example.com" },
      "assignee": null,
      "url": "https://helpdesk.example.com/conversations/42",
      "created_at": "2026-12-05T09:58:12+00:00",
      "updated_at": "2026-12-05T10:00:00+00:00"
    },
    "message": {
      "id": 981,
      "body": "<p>Hi, I'd like a refund.</p>",
      "body_text": "Hi, I'd like a refund.",
      "source": "email",
      "author": { "type": "customer", "id": 7, "name": "Jane Doe", "email": "jane@example.com" },
      "send_at": null,
      "created_at": "2026-12-05T10:00:00+00:00"
    }
  }
}
```

`id` is unique for each delivery and stays the same across retries. Use it to ignore duplicates.

## Verifying the signature

Each webhook has its own signing secret (`whsec_…`), shown in settings. The signature is an HMAC-SHA256 of the timestamp, a dot, and the **raw** request body:

```
signature = hex(HMAC_SHA256(secret, timestamp + "." + raw_body))
```

Compare it with the `X-FusterAI-Signature` header (after `sha256=`) in constant time. Also reject requests whose timestamp is more than 5 minutes old, so a captured request cannot be replayed.

**PHP**

```php
$body = file_get_contents('php://input');
$timestamp = $_SERVER['HTTP_X_FUSTERAI_TIMESTAMP'] ?? '';
$expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);

if (! hash_equals($expected, $_SERVER['HTTP_X_FUSTERAI_SIGNATURE'] ?? '') || abs(time() - (int) $timestamp) > 300) {
    http_response_code(401);
    exit;
}
```

**Node.js**

```js
import crypto from 'node:crypto';

function verify(rawBody, headers, secret) {
    const timestamp = headers['x-fusterai-timestamp'];
    const expected = 'sha256=' + crypto.createHmac('sha256', secret).update(`${timestamp}.${rawBody}`).digest('hex');
    const given = headers['x-fusterai-signature'] ?? '';

    return given.length === expected.length
        && crypto.timingSafeEqual(Buffer.from(given), Buffer.from(expected))
        && Math.abs(Date.now() / 1000 - Number(timestamp)) <= 300;
}
```

## Delivery and retries

- Respond with any `2xx` status within 10 seconds. Do slow work after responding.
- Any other status, a timeout, or a connection error is retried up to 5 attempts in total: after 1 minute, 5 minutes, 30 minutes and 2 hours.
- Redirects are not followed. Use the final URL.
- Deliveries are sent by the queue worker (Horizon) on the `webhooks` queue, so it must be running.
- The last 10 deliveries per webhook are shown in settings with their status and HTTP code. Response bodies are never stored. Delivery logs are deleted after 30 days.
- Disabling a webhook stops all pending retries of real events.

## Allowed URLs

URLs must use `http` or `https` and point at a public address. Private, loopback and cloud-metadata addresses (`localhost`, `10.x`, `192.168.x`, `169.254.169.254`, …) are refused when saving and again before every delivery. This stops a webhook from being used to reach internal services. A workspace can have up to 20 webhooks.
