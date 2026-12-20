<?php
/**
 * @var string $recipientName
 * @var string $docTitle
 * @var string $editorName
 * @var string $viewUrl
 * @var string $systemName
 * @var string|null $excerpt
 * @var string|null $updatedAt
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
  <title>Documento Atualizado — <?php echo $esc($sysName); ?></title>
</head>
<body style="margin:0;padding:0;background:#f4f6f9;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f6f9;padding:24px 12px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:10px;border:1px solid #e5e7eb;overflow:hidden;">
          <tr>
            <td style="background:#0f766e;padding:24px 28px;">
              <p style="margin:0;font-size:12px;font-weight:bold;letter-spacing:0.08em;text-transform:uppercase;color:#ccfbf1;"><?php echo $esc($sysName); ?> — Notificação de Documento</p>
              <h1 style="margin:8px 0 0;font-size:20px;line-height:1.35;color:#ffffff;font-weight:700;">Documento que você segue foi atualizado</h1>
            </td>
          </tr>
          <tr>
            <td style="padding:24px 28px 12px;">
              <p style="margin:0 0 14px;font-size:15px;line-height:1.55;">Olá <strong><?php echo $esc($recipientName); ?></strong>,</p>
              <p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#374151;">
                O documento <strong><?php echo $esc($docTitle); ?></strong> foi atualizado recentemente por <strong><?php echo $esc($editorName); ?></strong><?php echo !empty($updatedAt) ? ' em ' . $esc($updatedAt) : ''; ?>.
              </p>

              <?php if (!empty($excerpt)): ?>
              <div style="background:#f8fafc;border:1px solid #e2e8f0;border-left:4px solid #0f766e;border-radius:6px;padding:14px 16px;margin:16px 0;">
                <p style="margin:0 0 6px;font-size:11px;font-weight:bold;color:#64748b;text-transform:uppercase;letter-spacing:0.05em;">Resumo das alterações</p>
                <p style="margin:0;font-size:13px;line-height:1.55;color:#334155;"><?php echo $esc($excerpt); ?></p>
              </div>
              <?php endif; ?>

              <table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;margin:24px 0 12px;">
                <tr>
                  <td align="center">
                    <a href="<?php echo $esc($viewUrl); ?>" style="display:inline-block;background:#0f766e;color:#ffffff;font-size:15px;font-weight:bold;text-decoration:none;padding:14px 32px;border-radius:6px;">
                      Visualizar Documento Atualizado
                    </a>
                  </td>
                </tr>
              </table>

              <p style="margin:16px 0 0;font-size:12px;color:#94a3b8;line-height:1.5;">
                Você recebeu este aviso porque marcou para acompanhar/seguir este documento. Para deixar de receber avisos sobre ele, acesse o documento e desmarque a opção "Seguindo".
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

