<?php
declare(strict_types=1);

namespace DoubleA;

/**
 * Dados gerais do negócio e regras de marcação, editáveis no painel (Definições).
 * Campos de texto vazios são mostrados no site como "A definir" (conteúdo provisório).
 */
final class Settings
{
    /**
     * Definição de cada campo: tipo, valor por omissão, rótulo e grupo do formulário.
     * Tipos: text, textarea, email, url, tel, bool, int, choice.
     * O grupo "avisos" é editado na página App e avisos, não em Definições.
     */
    public const FIELDS = [
        // Negócio
        'business_name'    => ['type' => 'text', 'default' => 'DoubleA', 'label' => 'Nome da barbearia', 'group' => 'negocio', 'max' => 80],
        'phone'            => ['type' => 'tel', 'default' => '', 'label' => 'Telefone / telemóvel', 'group' => 'negocio', 'max' => 20],
        'email'            => ['type' => 'email', 'default' => '', 'label' => 'Email de contacto', 'group' => 'negocio', 'max' => 160],
        'address_line'     => ['type' => 'text', 'default' => '', 'label' => 'Morada (rua e número)', 'group' => 'negocio', 'max' => 160],
        'postal_code'      => ['type' => 'text', 'default' => '', 'label' => 'Código postal', 'group' => 'negocio', 'max' => 12],
        'city'             => ['type' => 'text', 'default' => 'Braga', 'label' => 'Localidade', 'group' => 'negocio', 'max' => 80],
        'maps_url'         => ['type' => 'url', 'default' => '', 'label' => 'Ligação para o mapa (Google Maps, Apple Maps...)', 'group' => 'negocio', 'max' => 500],
        'show_location'    => ['type' => 'bool', 'default' => '0', 'label' => 'Mostrar a localização no site (morada, localidade, mapa e "Onde estamos")', 'group' => 'negocio'],
        'directions_note'  => ['type' => 'textarea', 'default' => '', 'label' => 'Como chegar / estacionamento', 'group' => 'negocio', 'max' => 400],
        'instagram_url'    => ['type' => 'url', 'default' => '', 'label' => 'Instagram (URL)', 'group' => 'negocio', 'max' => 300],
        'facebook_url'     => ['type' => 'url', 'default' => '', 'label' => 'Facebook (URL)', 'group' => 'negocio', 'max' => 300],
        'tiktok_url'       => ['type' => 'url', 'default' => '', 'label' => 'TikTok (URL)', 'group' => 'negocio', 'max' => 300],
        'payment_note'     => ['type' => 'textarea', 'default' => '', 'label' => 'Formas de pagamento aceites no local', 'group' => 'negocio', 'max' => 300],
        'hours_confirmed'  => ['type' => 'bool', 'default' => '0', 'label' => 'O horário de funcionamento já é o definitivo (retira a etiqueta "provisório")', 'group' => 'negocio'],
        'demo_mode'        => ['type' => 'bool', 'default' => '1', 'label' => 'Mostrar aviso "versão de demonstração com dados provisórios"', 'group' => 'negocio'],

        // Marcações
        'staff_selection_enabled' => ['type' => 'bool', 'default' => '1', 'label' => 'Permitir que o cliente escolha o profissional', 'group' => 'marcacoes'],
        'auto_confirm'            => ['type' => 'bool', 'default' => '1', 'label' => 'Confirmar marcações automaticamente (desligado: ficam pendentes até confirmar no painel)', 'group' => 'marcacoes'],
        'slot_step_min'           => ['type' => 'int', 'default' => '15', 'label' => 'Intervalo entre horários propostos (minutos)', 'group' => 'marcacoes', 'min' => 5, 'max' => 120],
        'buffer_min'              => ['type' => 'int', 'default' => '0', 'label' => 'Intervalo de preparação entre marcações (minutos)', 'group' => 'marcacoes', 'min' => 0, 'max' => 60],
        'min_notice_min'          => ['type' => 'int', 'default' => '60', 'label' => 'Antecedência mínima para marcar (minutos)', 'group' => 'marcacoes', 'min' => 0, 'max' => 10080],
        'max_advance_days'        => ['type' => 'int', 'default' => '60', 'label' => 'Marcações até quantos dias no futuro', 'group' => 'marcacoes', 'min' => 1, 'max' => 365],
        'allow_customer_cancel'   => ['type' => 'bool', 'default' => '1', 'label' => 'O cliente pode cancelar online através da ligação da marcação', 'group' => 'marcacoes'],
        'cancel_min_hours'        => ['type' => 'int', 'default' => '24', 'label' => 'Cancelamento online até quantas horas antes', 'group' => 'marcacoes', 'min' => 0, 'max' => 720],
        'cancellation_policy'     => ['type' => 'textarea', 'default' => '', 'label' => 'Regras de cancelamento (texto mostrado ao cliente)', 'group' => 'marcacoes', 'max' => 800],
        'change_policy'           => ['type' => 'textarea', 'default' => '', 'label' => 'Regras para alterar uma marcação (texto mostrado ao cliente)', 'group' => 'marcacoes', 'max' => 800],
        'late_policy'             => ['type' => 'textarea', 'default' => '', 'label' => 'O que acontece em caso de atraso', 'group' => 'marcacoes', 'max' => 600],

        // Avisos (página App e avisos)
        'reminder_min'            => ['type' => 'choice', 'default' => '60', 'label' => 'Quando lembrar o cliente', 'group' => 'avisos', 'options' => [
            '0' => 'Não lembrar', '30' => '30 minutos antes', '60' => '1 hora antes', '120' => '2 horas antes', '180' => '3 horas antes', '1440' => '1 dia antes',
        ]],

        // Privacidade
        'controller_name'        => ['type' => 'text', 'default' => '', 'label' => 'Entidade responsável pelos dados (nome legal)', 'group' => 'privacidade', 'max' => 160],
        'controller_nif'         => ['type' => 'text', 'default' => '', 'label' => 'NIF da entidade responsável', 'group' => 'privacidade', 'max' => 20],
        'privacy_email'          => ['type' => 'email', 'default' => '', 'label' => 'Email para pedidos de privacidade (RGPD)', 'group' => 'privacidade', 'max' => 160],
        'data_retention_months'  => ['type' => 'int', 'default' => '24', 'label' => 'Anonimizar dados de clientes de marcações com mais de (meses)', 'group' => 'privacidade', 'min' => 1, 'max' => 120],
    ];

    public const GROUPS = [
        'negocio' => 'Dados do negócio',
        'marcacoes' => 'Regras de marcação',
        'privacidade' => 'Privacidade',
    ];

    /** @var array<string,string>|null */
    private ?array $cache = null;

    public function __construct(private Database $db)
    {
    }

    /** @return array<string,string> */
    public function all(): array
    {
        if ($this->cache === null) {
            $values = [];
            foreach (self::FIELDS as $key => $def) {
                $values[$key] = (string) $def['default'];
            }
            foreach ($this->db->all('SELECT setting_key AS k, setting_value AS v FROM settings') as $row) {
                if (array_key_exists($row['k'], $values)) {
                    $values[$row['k']] = (string) $row['v'];
                }
            }
            $this->cache = $values;
        }
        return $this->cache;
    }

    public function get(string $key): string
    {
        return $this->all()[$key] ?? '';
    }

    public function bool(string $key): bool
    {
        return $this->get($key) === '1';
    }

    public function int(string $key): int
    {
        return (int) $this->get($key);
    }

    /** @param array<string,string> $values */
    public function save(array $values): void
    {
        $this->db->transaction(function (Database $db) use ($values) {
            foreach ($values as $key => $value) {
                if (!array_key_exists($key, self::FIELDS)) {
                    continue;
                }
                $db->run('DELETE FROM settings WHERE setting_key = ?', [$key]);
                $db->run('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)', [$key, $value]);
            }
        });
        $this->cache = null;
    }

    /**
     * Valida os dados do formulário de definições.
     *
     * @param array<string,mixed> $input
     * @return array{0: array<string,string>, 1: array<string,string>} [valores, erros]
     */
    public static function validate(array $input, string $group): array
    {
        $values = [];
        $errors = [];
        foreach (self::FIELDS as $key => $def) {
            if ($def['group'] !== $group) {
                continue;
            }
            $raw = $input[$key] ?? null;
            switch ($def['type']) {
                case 'bool':
                    $values[$key] = $raw ? '1' : '0';
                    break;
                case 'int':
                    $s = trim((string) $raw);
                    if (!preg_match('/^\d+$/', $s) || (int) $s < $def['min'] || (int) $s > $def['max']) {
                        $errors[$key] = sprintf('Indica um número entre %d e %d.', $def['min'], $def['max']);
                    }
                    $values[$key] = $s;
                    break;
                case 'choice':
                    $values[$key] = (string) $raw;
                    if (!array_key_exists($values[$key], $def['options'])) {
                        $errors[$key] = 'Escolhe uma das opções.';
                    }
                    break;
                default:
                    $s = trim(str_replace("\r\n", "\n", (string) $raw));
                    if (mb_strlen($s) > ($def['max'] ?? 500)) {
                        $errors[$key] = sprintf('Máximo de %d caracteres.', $def['max']);
                    } elseif ($s !== '' && $def['type'] === 'email' && !filter_var($s, FILTER_VALIDATE_EMAIL)) {
                        $errors[$key] = 'Indica um email válido, por exemplo nome@dominio.pt.';
                    } elseif ($s !== '' && $def['type'] === 'url' && !Validator::isHttpUrl($s)) {
                        $errors[$key] = 'Indica um endereço completo, a começar por https://';
                    } elseif ($s !== '' && $def['type'] === 'tel' && !Validator::isPhone($s)) {
                        $errors[$key] = 'Indica um número de telefone válido.';
                    }
                    $values[$key] = $s;
            }
        }
        if ($group === 'negocio' && ($values['business_name'] ?? '') === '') {
            $errors['business_name'] = 'O nome da barbearia é obrigatório.';
        }
        return [$values, $errors];
    }
}
