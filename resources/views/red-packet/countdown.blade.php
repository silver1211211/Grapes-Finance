<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Claiming Reward...</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            background: #0f0c29;
            background: linear-gradient(135deg, #0f0c29, #302b63, #24243e);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
        }

        .card {
            background: rgba(255, 255, 255, 0.07);
            border: 1px solid rgba(255, 255, 255, 0.12);
            border-radius: 20px;
            padding: 48px 40px;
            text-align: center;
            max-width: 360px;
            width: 90%;
        }

        .icon {
            font-size: 52px;
            margin-bottom: 16px;
        }

        .title {
            color: #fff;
            font-size: 20px;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .subtitle {
            color: rgba(255,255,255,0.55);
            font-size: 14px;
            margin-bottom: 36px;
        }

        .countdown-ring {
            position: relative;
            width: 100px;
            height: 100px;
            margin: 0 auto 28px;
        }

        .countdown-ring svg {
            transform: rotate(-90deg);
        }

        .countdown-ring circle {
            fill: none;
            stroke-width: 6;
        }

        .ring-bg { stroke: rgba(255,255,255,0.1); }

        .ring-fg {
            stroke: #f5a623;
            stroke-linecap: round;
            stroke-dasharray: 283;
            stroke-dashoffset: 0;
            transition: stroke-dashoffset 1s linear;
        }

        .countdown-number {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            font-size: 36px;
            font-weight: 700;
            color: #f5a623;
        }

        .redirect-msg {
            color: rgba(255,255,255,0.4);
            font-size: 12px;
        }
    </style>
</head>
<body>
    <div class="card">
        <div class="icon">🎁</div>
        <div class="title">Processing Your Reward</div>
        <div class="subtitle">Please wait while we credit your account...</div>

        <div class="countdown-ring">
            <svg width="100" height="100" viewBox="0 0 100 100">
                <circle class="ring-bg" cx="50" cy="50" r="45"/>
                <circle class="ring-fg" id="ring" cx="50" cy="50" r="45"/>
            </svg>
            <div class="countdown-number" id="counter">{{ $seconds }}</div>
        </div>

        <div class="redirect-msg">You will be redirected automatically.</div>
    </div>

    <script>
        const total     = {{ $seconds }};
        const dest      = @json($destination);
        const ring      = document.getElementById('ring');
        const counter   = document.getElementById('counter');
        const circumference = 2 * Math.PI * 45;

        ring.style.strokeDasharray  = circumference;
        ring.style.strokeDashoffset = 0;

        let count = total;

        const timer = setInterval(() => {
            count--;
            counter.textContent = count;

            // Shrink the ring proportionally
            ring.style.strokeDashoffset = circumference * (1 - count / total);

            if (count <= 0) {
                clearInterval(timer);
                window.location.href = dest;
            }
        }, 1000);
    </script>
</body>
</html>
