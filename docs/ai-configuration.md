# AI Configuration Guide

- Navigate to **Settings -> AI & Integrations**.
- Supported providers: **OpenAI**, **OpenRouter**, **Anthropic Claude**, **Google Gemini**, and **Custom OpenAI-Compatible** endpoints.
- API keys are encrypted at rest with AES-256-GCM using `storage/.app.key` (never sent to browser JS, logs, prompts, or backups).
- Custom endpoint URLs are validated to block localhost/private/internal networks (SSRF protection).
- When no external provider is configured, the AI Assistant operates in **Local Tool Engine** mode — returning verified database metrics, charts, and approval proposals privately without any data leaving the server.
- System prompts guide formatting and behavior, while actual security and write restrictions are enforced strictly by PHP backend authorization and the Owner-only approval workflow.
