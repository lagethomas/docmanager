<?php
/**
 * @var string $recipientName
 * @var string $docTitle
 * @var string $viewUrl
 * @var string $systemName
 */
$esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$sysName = !empty($systemName) ? $systemName : 'DocManager';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Acompanhamento Ativado — <?php echo $esc($sysName); ?></title>
</head>
<body style="margin:0;padding:0;background:#f4f6f9;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f6f9;padding:24px 12px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:10px;border:1px solid #e5e7eb;overflow:hidden;">
          <tr>
            <td style="background:#4338ca;padding:24px 28px;">
              <p style="margin:0;font-size:12px;font-weight:bold;letter-spacing:0.08em;text-transform:uppercase;color:#e0e7ff;"><?php echo $esc($sysName); ?> — Inscrição em Documento</p>
              <h1 style="margin:8px 0 0;font-size:20px;line-height:1.35;color:#ffffff;font-weight:700;">Você agora está seguindo este documento</h1>
            </td>
          </tr>
          <tr>
            <td style="padding:24px 28px 12px;">
              <p style="margin:0 0 14px;font-size:15px;line-height:1.55;">Olá <strong><?php echo $esc($recipientName); ?></strong>,</p>
              <p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#374151;">
                Confirmamos que você começou a seguir o documento <strong><?php echo $esc($docTitle); ?></strong>.
              </p>
              <p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#374151;">
                Sempre que este documento for revisado, aprovado ou sofrer alterações importantes, você receberá um alerta automático por e-mail com as atualizações.
              </p>

              <table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;margin:24px 0 12px;">
                <tr>
                  <td align="center">
                    <a href="<?php echo $esc($viewUrl); ?>" style="display:inline-block;background:#4338ca;color:#ffffff;font-size:15px;font-weight:bold;text-decoration:none;padding:14px 32px;border-radius:6px;">
                      Acessar Documento
                    </a>
                  </td>
                </tr>
              </table>

              <p style="margin:16px 0 0;font-size:12px;color:#94a3b8;line-height:1.5;">
                Caso não deseje mais acompanhar as atualizações, acesse o documento a qualquer momento e clique no botão "Seguindo" para cancelar a inscrição.
              </p>
            </td>
          </tr>
          <tr>
            <td style="padding:16px 28px 24px;border-top:1px solid #e5e7eb;">
              <p style="margin:0;font-size:12px;color:#94a3b8;">Este é um e-mail automático gerado pelo <?php echo $esc($sysName); ?>. Não responda a esta mensagem.</p>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>

