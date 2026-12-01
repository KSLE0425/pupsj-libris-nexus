{{-- resources/views/kiosk/not-terminal.blade.php — shown when a kiosk page is opened on a device that isn't a registered kiosk terminal --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kiosk Only — PUPSJ Libris</title>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/auth.css') }}">
</head>
<body>
<div class="split-card">

    <div class="hero-side"></div>

    <div class="login-side">

        <div class="seal-circle">
            <svg width="34" height="34" viewBox="0 0 24 24" fill="#F5E642" xmlns="http://www.w3.org/2000/svg">
                <path d="M18 2H6c-1.1 0-2 .9-2 2v16c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2zM6 4h5v8l-2.5-1.5L6 12V4z"/>
            </svg>
        </div>

        <h1 class="login-title">Kiosk Only</h1>
        <p class="login-subtitle">Borrowing and returning happen at the library's self-service kiosk.</p>

        <div class="error-box">
            This page only works on the kiosk terminal inside the library. Please go to the library to borrow or return books.
        </div>

        <a href="{{ route('student.login') }}" class="submit-btn" style="display:block;text-align:center;text-decoration:none;">Student Portal</a>

        <p class="register-text">
            Faculty? <a href="{{ route('faculty.login') }}">Go to the faculty portal</a>
        </p>

        <a href="{{ route('landing') }}" class="back-link">← Back to home</a>
    </div>
</div>
</body>
</html>
