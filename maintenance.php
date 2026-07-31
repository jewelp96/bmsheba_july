<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>রক্ষণাবেক্ষণ চলছে | BM Union School</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #4facfe;
            --secondary-color: #00f2fe;
        }
        body {
            margin: 0;
            padding: 0;
            font-family: 'Segoe UI', Arial, sans-serif;
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            position: relative;
        }

        /* ব্যাকগ্রাউন্ড অ্যানিমেশন */
        .bubbles {
            position: absolute;
            top: 0; left: 0; width: 100%; height: 100%;
            z-index: 1;
        }
        .bubble {
            position: absolute;
            list-style: none;
            display: block;
            background: rgba(255, 255, 255, 0.2);
            bottom: -150px;
            animation: animate 25s linear infinite;
            border-radius: 50%;
        }
        @keyframes animate {
            0% { transform: translateY(0) rotate(0deg); opacity: 1; }
            100% { transform: translateY(-1000px) rotate(720deg); opacity: 0; }
        }

        /* মেইন কার্ড ডিজাইন */
        .card {
            background: rgba(255, 255, 255, 0.15);
            backdrop-filter: blur(15px);
            -webkit-backdrop-filter: blur(15px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            padding: 50px;
            border-radius: 30px;
            text-align: center;
            color: white;
            box-shadow: 0 8px 32px 0 rgba(31, 38, 135, 0.37);
            z-index: 10;
            max-width: 550px;
            width: 90%;
        }

        .icon-box {
            position: relative;
            display: inline-block;
            margin-bottom: 30px;
        }
        .icon {
            font-size: 70px;
            animation: wrench-move 2.5s ease-in-out infinite;
        }
        @keyframes wrench-move {
            0%, 100% { transform: rotate(-12deg); }
            50% { transform: rotate(12deg); }
        }

        h1 { font-size: 2.2rem; margin-bottom: 10px; text-shadow: 2px 2px 4px rgba(0,0,0,0.2); }
        p { font-size: 1.1rem; opacity: 0.9; margin-bottom: 35px; }

        /* টাইমার ডিজাইন */
        .timer-container {
            display: flex;
            justify-content: center;
            gap: 20px;
            margin-bottom: 30px;
        }
        .time-box {
            background: rgba(255, 255, 255, 0.2);
            padding: 15px;
            border-radius: 15px;
            min-width: 70px;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }
        .time-box span { display: block; font-size: 28px; font-weight: bold; }
        .time-box label { font-size: 12px; opacity: 0.8; }

        .footer-note { font-size: 14px; margin-top: 20px; opacity: 0.7; border-top: 1px solid rgba(255,255,255,0.2); padding-top: 20px; }
    </style>
</head>
<body>

    <div class="bubbles">
        <div class="bubble" style="width: 80px; height: 80px; left: 25%; animation-delay: 0s;"></div>
        <div class="bubble" style="width: 20px; height: 20px; left: 10%; animation-delay: 2s;"></div>
        <div class="bubble" style="width: 50px; height: 50px; left: 70%; animation-delay: 4s;"></div>
        <div class="bubble" style="width: 110px; height: 110px; left: 35%; animation-delay: 7s;"></div>
        <div class="bubble" style="width: 40px; height: 40px; left: 50%; animation-delay: 1s;"></div>
    </div>

    <div class="card">
        <div class="icon-box">
            <i class="fas fa-tools icon"></i>
        </div>
        <h1>সিস্টেম আপডেট চলছে</h1>
        <p>আমরা সিস্টেমের কার্যক্ষমতা বাড়ানোর জন্য কাজ করছি। দয়া করে একটু অপেক্ষা করুন।</p>
        
        <div class="timer-container">
            <div class="time-box"><span id="hour">00</span><label>ঘন্টা</label></div>
            <div class="time-box"><span id="min">00</span><label>মিনিট</label></div>
            <div class="time-box"><span id="sec">00</span><label>সেকেন্ড</label></div>
        </div>

        <div class="footer-note">
            &copy; <?= date('Y') ?> BM Union School & College <br>
            <small>কারিগরি সহযোগিতায়: Admin Team</small>
        </div>
    </div>

    <script>
        // আপনার টার্গেট টাইম সেট করুন (যেমন আজ রাত ১০টা)
        const targetDate = new Date("Feb 15, 2026 22:00:00").getTime();

        function updateTimer() {
            const now = new Date().getTime();
            const diff = targetDate - now;

            if (diff > 0) {
                document.getElementById('hour').innerText = String(Math.floor((diff / (1000 * 60 * 60)) % 24)).padStart(2, '0');
                document.getElementById('min').innerText = String(Math.floor((diff / 1000 / 60) % 60)).padStart(2, '0');
                document.getElementById('sec').innerText = String(Math.floor((diff / 1000) % 60)).padStart(2, '0');
            } else {
                // সময় শেষ হয়ে গেলে মেসেজ
                document.querySelector('.timer-container').innerHTML = "<h3>সিস্টেম এখনই চালু হচ্ছে...</h3>";
            }
        }
        setInterval(updateTimer, 1000);
        updateTimer();
    </script>
</body>
</html>