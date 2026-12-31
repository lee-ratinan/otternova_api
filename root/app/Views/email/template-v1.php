<!DOCTYPE html>
<html lang="{{lang}}" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<meta name="format-detection" content="telephone=no, date=no, address=no, email=no">
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<title>{{subject}}</title>
<!--[if mso]><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml><![endif]-->
<?php /* Light colours are inline, so they survive clients that drop <style>. Each block below is separate, so a client
     that rejects one still reads the others. */ ?>
<style>
:root { color-scheme: light dark; supported-color-schemes: light dark; }
body { margin: 0; padding: 0; width: 100%; -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
table { border-spacing: 0; }
img { border: 0; display: block; }
</style>
<style>
@media only screen and (max-width: 600px) {
  .m-page { padding: 20px 12px 28px !important; }
  .m-card { padding: 28px 20px !important; }
  .m-side { padding-left: 20px !important; padding-right: 20px !important; }
  .m-h1 { font-size: 22px !important; }
  .m-code { font-size: 32px !important; letter-spacing: 6px !important; }
  .m-btn { width: 100% !important; }
  .m-btn a { display: block !important; }
}
</style>
<style>
<?php /* Apple Mail, iOS Mail, Outlook for Mac, Thunderbird */ ?>
@media (prefers-color-scheme: dark) {
  .c-page { background-color: #0d1311 !important; }
  .c-card { background-color: #17201d !important; border-color: #2c3834 !important; }
  .c-panel { background-color: #202b27 !important; }
  .c-head { color: #f1f5f3 !important; }
  .c-text { color: #cfd8d4 !important; }
  .c-mute { color: #98a59f !important; }
  .c-link { color: #f0a06a !important; }
  .c-line { border-color: #2c3834 !important; }
  .c-btn { background-color: #f0a06a !important; }
  .c-btnt { color: #1d1208 !important; }
  .logo-black { display: none !important; }
  .logo-white { display: block !important; }
}
</style>
<style>
<?php /* Outlook.com and the Outlook apps: ogsc marks text they recoloured, ogsb backgrounds */ ?>
[data-ogsb] .c-page { background-color: #0d1311 !important; }
[data-ogsb] .c-card { background-color: #17201d !important; }
[data-ogsb] .c-panel { background-color: #202b27 !important; }
[data-ogsb] .c-btn { background-color: #f0a06a !important; }
[data-ogsc] .c-head { color: #f1f5f3 !important; }
[data-ogsc] .c-text { color: #cfd8d4 !important; }
[data-ogsc] .c-mute { color: #98a59f !important; }
[data-ogsc] .c-link { color: #f0a06a !important; }
[data-ogsc] .c-btnt { color: #1d1208 !important; }
[data-ogsc] .logo-black { display: none !important; }
[data-ogsc] .logo-white { display: block !important; }
</style>
</head>
<body class="c-page" style="margin:0;padding:0;background-color:#f1f4f2;">
<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;">{{preheader}}</div>
<table role="presentation" class="c-page" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f1f4f2" style="background-color:#f1f4f2;">
<tr><td class="m-page" align="center" style="padding:36px 16px 44px;">
<!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;margin:0 auto;{{font}}">

<?php /* Logo: /img/logo/ serves the festive logo in season. The black wordmark is the default; the white one replaces it
     in dark mode, and is kept from classic Outlook, which ignores display:none on images */ ?>
<tr><td class="m-side" align="left" style="padding:0 40px 20px;">
<?php if ($brand !== null): /* the white tile keeps a dark logo readable in dark mode */ ?>
<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
<?php if ($brand['logo_path'] !== null): $width = $brand['logo_shape'] === 'W' ? 96 : 48; ?>
<td bgcolor="#ffffff" style="background-color:#ffffff;border-radius:8px;padding:6px;"><img src="<?= esc($brand['logo_path']) ?>" width="<?= $width ?>" height="48" alt="" style="display:block;border:0;width:<?= $width ?>px;height:48px;"></td>
<td style="width:12px;font-size:1px;">&nbsp;</td>
<?php endif ?>
<td class="c-head" style="{{font}}font-size:20px;line-height:1.3;font-weight:700;color:#14201c;"><?= esc($brand['name']) ?></td>
</tr></table>
<?php else: ?>
<a href="https://otternova.com" style="text-decoration:none;">
<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
<td style="padding-right:12px;"><img src="https://assets.otternova.com/img/logo/" width="44" height="44" alt="" style="display:block;border:0;width:44px;height:44px;"></td>
<td class="c-head" style="{{font}}font-size:20px;font-weight:700;color:#14201c;"><img class="logo-black" src="https://assets.otternova.com/img/otternova-text-logo-black.png" width="148" height="24" alt="OtterNova" style="display:block;border:0;width:148px;height:24px;"><!--[if !mso]><!--><img class="logo-white" src="https://assets.otternova.com/img/otternova-text-logo-white.png" width="148" height="24" alt="OtterNova" style="display:none;border:0;width:148px;height:24px;"><!--<![endif]--></td>
</tr></table></a>
<?php endif ?>
</td></tr>

<?php /* Card */ ?>
<tr><td class="c-card m-card" align="left" bgcolor="#ffffff" style="background-color:#ffffff;border:1px solid #dfe5e2;border-radius:12px;padding:40px;">
<h1 class="c-head m-h1" style="margin:0 0 20px;{{font}}font-size:25px;line-height:1.35;font-weight:700;color:#14201c;">{{subject}}</h1>
{{email_content}}<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td class="c-line c-text" style="border-top:1px solid #dfe5e2;padding-top:22px;{{font}}font-size:15px;line-height:1.65;color:#33403b;">
{{closing_message}}{{best_regards}}<br><strong class="c-head" style="color:#14201c;">{{team_name}}</strong>
</td></tr></table>
</td></tr>

<?php /* Footer */ ?>
<tr><td class="c-mute m-side" align="left" style="padding:24px 40px 0;{{font}}font-size:13px;line-height:1.7;color:#5a6761;">
<?php if ($brand !== null): ?>
{{sent_by}} &nbsp;·&nbsp; <a class="c-mute" href="https://otternova.com/privacy-policy" style="color:#5a6761;">{{privacy_policy}}</a>
<?php else: ?>
<a class="c-mute" href="https://otternova.com" style="color:#5a6761;">otternova.com</a> &nbsp;·&nbsp;
<a class="c-mute" href="mailto:support@otternova.com" style="color:#5a6761;">{{contact_support}}</a> &nbsp;·&nbsp;
<a class="c-mute" href="https://otternova.com/privacy-policy" style="color:#5a6761;">{{privacy_policy}}</a><br><br>
<strong>{{company_name}}</strong><br>{{company_address_line}}
© 2025-{{year}} OtterNova. {{all_rights_reserved}}
<?php endif ?>
</td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr></table>
</body>
</html>
