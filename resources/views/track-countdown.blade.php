<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Claiming Reward — Grapes Finance</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: linear-gradient(135deg, #4a0072 0%, #7b1fa2 50%, #6a1b9a 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
        }

        .card {
            background: rgba(255,255,255,0.10);
            backdrop-filter: blur(12px);
            border: 1px solid rgba(255,255,255,0.20);
            border-radius: 24px;
            padding: 48px 40px;
            text-align: center;
            width: 100%;
            max-width: 400px;
            margin: 16px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.35);
        }

        .emoji { font-size: 56px; margin-bottom: 16px; display: block; }

        h1 {
            font-size: 22px;
            font-weight: 700;
            margin-bottom: 8px;
            letter-spacing: -0.3px;
        }

        .subtitle {
            font-size: 14px;
            opacity: 0.75;
            margin-bottom: 36px;
            line-height: 1.5;
        }

        /* Countdown ring */
        .ring-wrap {
            position: relative;
            width: 120px;
            height: 120px;
            margin: 0 auto 32px;
        }

        .ring-svg {
            transform: rotate(-90deg);
            width: 120px;
            height: 120px;
        }

        .ring-bg {
            fill: none;
            stroke: rgba(255,255,255,0.15);
            stroke-width: 8;
        }

        .ring-progress {
            fill: none;
            stroke: #fff;
            stroke-width: 8;
            stroke-linecap: round;
            stroke-dasharray: 339.29;  /* 2π × 54 */
            stroke-dashoffset: 0;
            transition: stroke-dashoffset 1s linear;
        }

        .ring-number {
            position: absolute;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 42px;
            font-weight: 800;
            line-height: 1;
        }

        /* Status messages */
        .status {
            font-size: 14px;
            opacity: 0.85;
            min-height: 20px;
            margin-bottom: 8px;
        }

        .bar {
            height: 4px;
            background: rgba(255,255,255,0.15);
            border-radius: 2px;
            overflow: hidden;
            margin-top: 24px;
        }

        .bar-fill {
            height: 100%;
            background: #fff;
            border-radius: 2px;
            width: 0%;
            transition: width 1s linear;
        }

        /* Success state */
        .success-icon { font-size: 56px; display: none; margin-bottom: 16px; }
        .success-msg  { display: none; font-size: 18px; font-weight: 700; margin-bottom: 8px; }
        .success-sub  { display: none; font-size: 13px; opacity: 0.75; }
    </style>
</head>
<body>
<div class="card" id="card">

    <span class="emoji" id="emoji">🧧</span>
    <h1>{{ $taskTitle }}</h1>
    <p class="subtitle">Hold on! Your reward is being prepared.<br>Please wait for the countdown.</p>

    <div class="ring-wrap">
        <svg class="ring-svg" viewBox="0 0 120 120">
            <circle class="ring-bg" cx="60" cy="60" r="54"/>
            <circle class="ring-progress" id="ring" cx="60" cy="60" r="54"/>
        </svg>
        <div class="ring-number" id="counter">{{ $seconds }}</div>
    </div>

    <p class="status" id="status">Verifying your link…</p>
    <div class="bar"><div class="bar-fill" id="barFill"></div></div>

    <span class="success-icon" id="successIcon">✅</span>
    <p class="success-msg" id="successMsg">Reward Claimed!</p>
    <p class="success-sub" id="successSub">Redirecting you now…</p>
</div>

<script>
(function () {
    const SECONDS     = {{ $seconds }};
    const TOKEN       = {{ json_encode($token) }};
    const PROCESS_URL = {{ json_encode(route('track.art.process')) }};
    const CSRF        = document.querySelector('meta[name="csrf-token"]').content;

    const ring     = document.getElementById('ring');
    const counter  = document.getElementById('counter');
    const status   = document.getElementById('status');
    const barFill  = document.getElementById('barFill');
    const circumf  = 2 * Math.PI * 54; // 339.29

    let remaining = SECONDS;

    // Kick off first tick after a short delay so transition is visible
    setTimeout(tick, 400);

    function tick() {
        remaining--;

        // Update ring
        const progress = (SECONDS - remaining) / SECONDS;
        ring.style.strokeDashoffset = circumf * (1 - progress);
        barFill.style.width = (progress * 100) + '%';
        counter.textContent = remaining;
        status.textContent  = remaining > 0
            ? 'Please wait ' + remaining + ' second' + (remaining === 1 ? '' : 's') + '…'
            : 'Processing your reward…';

        if (remaining > 0) {
            setTimeout(tick, 1000);
        } else {
            processClaim();
        }
    }

    function processClaim() {
        fetch(PROCESS_URL, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN':  CSRF,
                'Accept':        'application/json',
            },
            body: JSON.stringify({ token: TOKEN }),
        })
        .then(r => r.json())
        .then(data => {
            showSuccess(data.destination || 'https://t.me/');
        })
        .catch(() => {
            showSuccess({{ json_encode($destination) }});
        });
    }

    function showSuccess(destination) {
        // Swap content
        document.getElementById('emoji').style.display        = 'none';
        document.getElementById('successIcon').style.display  = 'block';
        document.getElementById('successMsg').style.display   = 'block';
        document.getElementById('successSub').style.display   = 'block';
        document.querySelector('.ring-wrap').style.display    = 'none';
        document.querySelector('.subtitle').style.display     = 'none';
        status.style.display                                   = 'none';
        document.querySelector('.bar').style.display           = 'none';

        setTimeout(function () {
            window.location.href = destination;
        }, 1500);
    }
})();
</script>
</body>
</html>
