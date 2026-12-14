<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{{ __('Not allowed') }} | Kairos ERP</title>
<style>
*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:#F2F3F5;color:#16191E;font:16px/1.6 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
main{max-width:520px;width:100%;background:#fff;border:1px solid #C8CCD2;border-radius:14px;padding:36px 30px}
h1{font-size:26px;line-height:1.25;margin:0 0 14px}p{margin:0 0 14px;color:#3a3f47}
a.btn{display:inline-block;margin-top:6px;padding:11px 20px;border-radius:8px;background:#1F4E86;color:#fff;text-decoration:none;font-weight:600}
a.btn:focus-visible{outline:3px solid #15335C;outline-offset:2px}
</style>
</head>
<body>
<main>
<h1>{{ __('This account isn’t allowed into Kairos ERP') }}</h1>
<p>{{ __('You signed in as :email, which isn’t an active ERP user.', ['email' => $email]) }}</p>
<p>{{ __('Ask an admin to add this email under Users, or sign out and use another account.') }}</p>
<a class="btn" href="/cdn-cgi/access/logout">{{ __('Sign out') }}</a>
</main>
</body>
</html>
