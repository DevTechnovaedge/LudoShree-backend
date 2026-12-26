<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Install Ludo Shree{{ $appVersion ? ' '.$appVersion : '' }}</title>
    <style>
        body { margin: 0; font-family: Arial, sans-serif; background: #f4f6fb; color: #1b1f2a; }
        main { max-width: 420px; margin: 0 auto; padding: 28px 18px 40px; }
        h1 { font-size: 24px; margin: 0 0 8px; }
        p { line-height: 1.45; }
        ol { padding-left: 20px; line-height: 1.6; }
        a.button { display: block; text-align: center; background: #1565c0; color: #fff; text-decoration: none; font-weight: 700; padding: 14px 16px; border-radius: 8px; margin: 18px 0; }
        .note { background: #fff4f4; border: 1px solid #f0c2c2; color: #8a1f1f; padding: 12px; border-radius: 8px; }
    </style>
</head>
<body>
    <main>
        <h1>Install the latest Ludo Shree{{ $appVersion ? ' '.$appVersion : '' }}</h1>
        <p>Downloading the file does not update the app. The update popup stays until this version is installed.</p>
        <a class="button" id="download-apk" href="{{ $fileUrl }}">Download merifactory.apk</a>
        <ol>
            <li>Wait for <strong>merifactory.apk</strong> to finish downloading.</li>
            <li>Open the downloaded file. On most phones it is in Downloads, or tap the download notification.</li>
            <li>Tap <strong>Install</strong>. If Android asks, allow install from this source.</li>
            <li>Open Ludo Shree again. The download popup closes after the new version is installed.</li>
        </ol>
        <p class="note">If the popup is still there, the old app is still installed. Install merifactory.apk, then open the app. Do not only download it again.</p>
    </main>
    <script>
        window.setTimeout(function () {
            window.location.href = @json($fileUrl);
        }, 400);
    </script>
</body>
</html>
