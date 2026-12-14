<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Create the first admin | Kairos ERP</title>
<style>
*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:#F2F3F5;color:#16191E;font:16px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
main{max-width:420px;width:100%;background:#fff;border:1px solid #C8CCD2;border-radius:14px;padding:32px}
h1{font-size:22px;margin:0 0 6px}p{margin:0 0 20px;color:#5B616B;font-size:14px}
label{display:block;font-size:14px;font-weight:600;margin:14px 0 4px}
input{width:100%;padding:10px 12px;border:1px solid #C8CCD2;border-radius:8px;font:inherit}
input:focus-visible,button:focus-visible{outline:3px solid #15335C;outline-offset:2px}
button{margin-top:22px;width:100%;padding:12px;border:0;border-radius:8px;background:#1F4E86;color:#fff;font:inherit;font-weight:600;cursor:pointer}
.err{color:#A12622;font-size:14px;margin:6px 0 0}
</style>
</head>
<body>
<main>
<h1>Create the first admin</h1>
<p>This page works once. After you submit it, it shuts itself off.</p>
<form method="post" action="/setup/{{ $token }}">
@csrf
<label for="name">Name</label>
<input id="name" name="name" value="{{ old('name') }}" required maxlength="100" autocomplete="name">
@error('name')<p class="err">{{ $message }}</p>@enderror
<label for="email">Email</label>
<input id="email" name="email" type="email" value="{{ old('email') }}" required maxlength="190" autocomplete="username">
@error('email')<p class="err">{{ $message }}</p>@enderror
<label for="password">Password (12+ characters)</label>
<input id="password" name="password" type="password" required minlength="12" autocomplete="new-password">
@error('password')<p class="err">{{ $message }}</p>@enderror
<label for="password_confirmation">Repeat password</label>
<input id="password_confirmation" name="password_confirmation" type="password" required minlength="12" autocomplete="new-password">
<button type="submit">Create admin</button>
</form>
</main>
</body>
</html>
