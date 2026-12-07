<?php

namespace Tests\Unit;

use App\Services\Muse\MuseGuardrails;
use Tests\TestCase;

class MuseGuardrailsTest extends TestCase
{
    public function test_general_question_passes_incoming_guardrails(): void
    {
        $guardrails = new MuseGuardrails;

        $this->assertNull($guardrails->evaluateIncoming('Hola, ¿qué horarios de atención tienen?'));
    }

    public function test_explicit_human_or_sensitive_request_triggers_immediate_escalation(): void
    {
        $guardrails = new MuseGuardrails;

        $response = $guardrails->evaluateIncoming('Necesito reportar un cargo no reconocido y hablar con un asesor');

        $this->assertNotNull($response);
        $this->assertTrue($response->escalated);
        $this->assertSame('escalated', $response->status);
        $this->assertSame('human_or_sensitive_request', $response->escalationReason);
    }

    public function test_unverified_balance_or_folio_query_triggers_escalation(): void
    {
        $guardrails = new MuseGuardrails;

        $response = $guardrails->evaluateIncoming('¿Cuál es mi saldo actual y el estado de mi trámite?');

        $this->assertNotNull($response);
        $this->assertTrue($response->escalated);
        $this->assertSame('unverified_private_data_requested', $response->escalationReason);
    }

    public function test_fabricated_folio_or_balance_in_muse_reply_is_blocked(): void
    {
        $guardrails = new MuseGuardrails;

        $folioBlocked = $guardrails->enforceOnReply('Tu solicitud quedó registrada con folio #MX-20491.');
        $balanceBlocked = $guardrails->enforceOnReply('Tu saldo actual es de $12,450.00 MXN.');

        $this->assertTrue($folioBlocked->escalated);
        $this->assertSame('guardrail_blocked_unverified_claim', $folioBlocked->escalationReason);
        $this->assertStringNotContainsString('MX-20491', $folioBlocked->reply);

        $this->assertTrue($balanceBlocked->escalated);
        $this->assertSame('guardrail_blocked_unverified_claim', $balanceBlocked->escalationReason);
        $this->assertStringNotContainsString('12,450', $balanceBlocked->reply);
    }

    public function test_safe_reply_and_muse_flagged_escalation_are_respected(): void
    {
        $guardrails = new MuseGuardrails;

        $safe = $guardrails->enforceOnReply('Puedes consultar tu estado de cuenta desde la app oficial.', false, null, 120);
        $this->assertFalse($safe->escalated);
        $this->assertSame('ok', $safe->status);
        $this->assertSame(120, $safe->latencyMs);

        $escalated = $guardrails->enforceOnReply('Te conecto con un especialista.', true, 'policy_review', 180);
        $this->assertTrue($escalated->escalated);
        $this->assertSame('escalated', $escalated->status);
        $this->assertSame('policy_review', $escalated->escalationReason);
        $this->assertContains('muse_escalated', $escalated->guardrailFlags);
    }
}
