<?php

namespace App\Services\Muse;

use Illuminate\Support\Str;

class MuseGuardrails
{
    /**
     * Keywords indicating explicit human escalation or high-risk/sensitive incidents.
     *
     * @var list<string>
     */
    private const HUMAN_OR_SENSITIVE_PATTERNS = [
        '/\b(hablar con (un )?(humano|asesor|agente|operador|persona))\b/u',
        '/\b(agente humano|asesor humano|soporte humano|atencion humana|persona real)\b/u',
        '/\b(fraude|estafa|robo|robaron|cargo no reconocido|cargos no reconocidos)\b/u',
        '/\b(bloquear (mi )?tarjeta|cancelar (mi )?(cuenta|tarjeta)|queja|reclamacion|condusef|demanda)\b/u',
    ];

    /**
     * Patterns asking for private/unverified account data, balances, folios, or live statuses.
     *
     * @var list<string>
     */
    private const UNVERIFIED_PRIVATE_DATA_PATTERNS = [
        '/\b(cual es mi saldo|mi saldo|consultar mi saldo|cuanto debo|mi deuda|mi limite de credito)\b/u',
        '/\b(estado de mi (tramite|solicitud|pedido|reporte|pago|cuenta)|estatus de mi)\b/u',
        '/\b(mi folio|numero de folio|folio de seguimiento|dame (un |mi )?folio)\b/u',
        '/\b(ya paso mi pago|confirmacion de (mi )?pago|movimientos de mi (tarjeta|cuenta)|ultimos movimientos)\b/u',
    ];

    /**
     * Patterns detecting unverified fabricated folios, ticket IDs, or account status claims in model output.
     *
     * @var list<string>
     */
    private const FABRICATED_OUTPUT_PATTERNS = [
        '/\b(folio|ticket|referencia|confirmacion|clave de rastreo)\s*(de seguimiento\s*)?(num(?:ero)?\.?|no\.?|#|:)?\s*[a-z0-9-]*\d[a-z0-9-]{2,}\b/u',
        '/\btu saldo( actual)? es de\s*\$?\s*\d/u',
        '/\btu (pago|deposito|abono)( ya)? fue (aprobado|confirmado|acreditado|procesado)\b/u',
        '/\btu (tramite|solicitud|reporte|pedido) (esta|fue|se encuentra) (aprobado|completado|autorizado|resuelto)\b/u',
        '/\bestatus\s*:\s*(aprobado|completado|autorizado|pagado|resuelto)\b/u',
    ];

    /**
     * Evaluates the inbound user message before querying MUSE.
     * Returns an escalation MuseResponse if guardrails require immediate human handoff.
     */
    public function evaluateIncoming(string $incomingMessage): ?MuseResponse
    {
        $normalized = $this->normalizeText($incomingMessage);

        foreach (self::HUMAN_OR_SENSITIVE_PATTERNS as $pattern) {
            if (preg_match($pattern, $normalized) === 1) {
                return new MuseResponse(
                    reply: $this->escalationReply(),
                    status: 'escalated',
                    escalated: true,
                    escalationReason: 'human_or_sensitive_request',
                    guardrailFlags: ['escalated_human_or_sensitive_request'],
                    latencyMs: 0,
                );
            }
        }

        foreach (self::UNVERIFIED_PRIVATE_DATA_PATTERNS as $pattern) {
            if (preg_match($pattern, $normalized) === 1) {
                return new MuseResponse(
                    reply: 'Por seguridad no puedo consultar ni confirmar saldos, folios o estatus privados por este medio sin verificación. '.$this->escalationReply(),
                    status: 'escalated',
                    escalated: true,
                    escalationReason: 'unverified_private_data_requested',
                    guardrailFlags: ['blocked_unverified_private_data_query'],
                    latencyMs: 0,
                );
            }
        }

        return null;
    }

    /**
     * Validates and sanitizes a raw reply returned by MUSE before sending it to Messenger.
     */
    public function enforceOnReply(
        string $rawReply,
        bool $museEscalated = false,
        ?string $museReason = null,
        int $latencyMs = 0,
    ): MuseResponse {
        $trimmed = trim($rawReply);

        if ($trimmed === '') {
            return new MuseResponse(
                reply: $this->escalationReply(),
                status: 'escalated',
                escalated: true,
                escalationReason: 'empty_muse_reply',
                guardrailFlags: ['empty_muse_reply'],
                latencyMs: $latencyMs,
            );
        }

        $normalizedReply = $this->normalizeText($trimmed);

        foreach (self::FABRICATED_OUTPUT_PATTERNS as $pattern) {
            if (preg_match($pattern, $normalizedReply) === 1) {
                return new MuseResponse(
                    reply: 'No puedo confirmar datos, folios o estatus sin verificación directa. '.$this->escalationReply(),
                    status: 'escalated',
                    escalated: true,
                    escalationReason: 'guardrail_blocked_unverified_claim',
                    guardrailFlags: ['blocked_unverified_data_or_folio'],
                    latencyMs: $latencyMs,
                );
            }
        }

        $maxLength = max(100, (int) config('services.messenger.max_reply_length', 1800));
        $clamped = Str::limit($trimmed, $maxLength, '...');
        $flags = $clamped !== $trimmed ? ['reply_truncated'] : [];

        if ($museEscalated) {
            $flags[] = 'muse_escalated';

            return new MuseResponse(
                reply: $clamped,
                status: 'escalated',
                escalated: true,
                escalationReason: $museReason ?: 'muse_requested_escalation',
                guardrailFlags: $flags,
                latencyMs: $latencyMs,
            );
        }

        return new MuseResponse(
            reply: $clamped,
            status: 'ok',
            escalated: false,
            escalationReason: null,
            guardrailFlags: $flags,
            latencyMs: $latencyMs,
        );
    }

    public function fallbackReply(): string
    {
        return (string) config(
            'services.muse.fallback_reply',
            'En este momento no pude procesar tu solicitud automáticamente. Un agente humano dará seguimiento a tu mensaje en breve.'
        );
    }

    public function escalationReply(): string
    {
        return (string) config(
            'services.muse.escalation_reply',
            'He canalizado tu consulta con un especialista humano para brindarte información verificada y seguimiento puntual.'
        );
    }

    private function normalizeText(string $value): string
    {
        $ascii = Str::ascii(mb_strtolower($value, 'UTF-8'));

        return trim((string) preg_replace('/\s+/', ' ', $ascii));
    }
}
