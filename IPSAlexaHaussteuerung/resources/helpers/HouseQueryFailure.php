<?php
declare(strict_types=1);

/** Fixed, credential-safe API diagnostics and spoken explanations. */
final class IAHHouseQueryFailure extends RuntimeException
{
    private const QUOTA_CODES = ['insufficient_quota', 'credit_balance_exhausted',
        'organization_usage_limit_exceeded', 'organization_spend_limit_exceeded',
        'project_spend_limit_exceeded', 'api_key_spend_limit_exceeded'];
    private const RATE_CODES = ['rate_limit_exceeded', 'rate_limit_error', 'slow_down'];

    private function __construct(int $status, private string $apiCode, private string $apiType)
    {
        parent::__construct('OpenAI-HTTP-Fehler, Status '.$status
            .($apiCode !== '' ? ' ('.$apiCode.')' : ''), $status);
    }

    public static function fromHttp(int $status, string $body): self
    {
        // Never retain or log the API's free-text message, payload or headers.
        $json = json_decode($body, true);
        $error = is_array($json['error'] ?? null) ? $json['error'] : [];
        $allowed = array_merge(self::QUOTA_CODES, self::RATE_CODES,
            ['server_is_overloaded', 'service_unavailable_error', 'invalid_api_key',
                'authentication_error', 'permission_denied', 'model_not_found']);
        $code = in_array($error['code'] ?? null, $allowed, true) ? $error['code'] : '';
        $type = in_array($error['type'] ?? null, $allowed, true) ? $error['type'] : '';
        return new self($status, $code, $type);
    }

    public static function result(Throwable $error): array
    {
        $status = (int)$error->getCode();
        $kind = match (true) {
            $error instanceof JsonException || in_array($error->getMessage(),
                ['Keine KI-Antwort','Keine Sprachantwort','Keine verwertbare Sprachantwort','Ungültiger Werkzeugaufruf','Zu viele Tool-Runden'],true) => 'api_invalid_response',
            str_starts_with($error->getMessage(),'API-Transportfehler') => 'api_transport',
            $error->getMessage()==='KI-Antwort widerspricht geprüften Daten' => 'api_invalid_answer',
            $status === 429 => 'api_rate_or_quota',
            in_array($status, [401, 403], true) => 'api_auth',
            $status >= 500 && $status <= 599 => 'api_unavailable',
            $status === 408 || in_array($error->getMessage(),
                ['API-Zeitlimit erreicht', 'Zeitbudget ausgeschöpft'], true) => 'api_timeout',
            in_array($error->getMessage(), ['api_key_missing', 'KI-Konfiguration unvollständig'], true)
                => 'api_configuration',
            default => 'backend_error',
        };
        $details = [];
        if ($error instanceof self) {
            $details = ['apiErrorCode'=>$error->apiCode, 'apiErrorType'=>$error->apiType];
            if ($status === 429) {
                if (in_array($error->apiCode, self::QUOTA_CODES, true)
                    || in_array($error->apiType, self::QUOTA_CODES, true)) $kind = 'api_quota';
                elseif (in_array($error->apiCode, self::RATE_CODES, true)
                    || in_array($error->apiType, self::RATE_CODES, true)) $kind = 'api_rate_limit';
            }
        }
        if($error instanceof self && $error->apiCode==='model_not_found')$kind='api_model';
        $answer = match ($kind) {
            'api_invalid_response' => 'Die API hat keine verwertbare Antwort geliefert.',
            'api_transport' => 'Die Verbindung zur KI-API konnte nicht hergestellt werden.',
            'api_invalid_answer' => 'Die API-Antwort stimmt nicht mit den gelesenen Hausdaten überein.',
            'api_model' => 'Das ausgewählte KI-Modell ist für diesen API-Zugriff nicht verfügbar. Bitte prüfe die Modellauswahl und den Modellzugriff.',
            'api_quota' => 'Die KI-Abfrage ist wegen eines Guthaben- oder Nutzungslimits gesperrt. Bitte prüfe Guthaben und Limits im OpenAI-API-Konto.',
            'api_rate_limit' => 'Die KI-Abfrage ist gerade wegen zu vieler Anfragen begrenzt. Bitte versuche es später erneut.',
            'api_rate_or_quota' => 'Die KI-Abfrage ist durch ein API-Limit blockiert. Bitte prüfe Guthaben und Nutzungslimits im OpenAI-API-Konto.',
            'api_auth' => 'Der KI-Zugriff wurde abgelehnt. Bitte prüfe den API-Schlüssel und seine Berechtigungen.',
            'api_configuration' => 'Für diese Frage fehlt die KI-Konfiguration. Bitte prüfe den API-Schlüssel in der Alexa-Instanz.',
            'api_timeout' => 'Die KI-Abfrage hat zu lange gedauert. Bitte versuche es erneut.',
            'api_unavailable' => 'Der KI-Dienst ist gerade nicht verfügbar. Bitte versuche es später erneut.',
            default => 'Die Hausabfrage konnte technisch nicht abgeschlossen werden. Bitte prüfe die Alexa-Diagnose in IP-Symcon.',
        };
        return ['handled'=>false, 'error'=>$error->getMessage(), 'errorKind'=>$kind,
            'httpStatus'=>($status >= 400 && $status <= 599) ? $status : 0,
            'failureAnswer'=>$answer] + $details;
    }
}
