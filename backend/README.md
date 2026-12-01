# V-Max Profit — Hostinger Website Deployment Guide

এই প্রোজেক্টটি **Hostinger**-এ পাবলিশ করার জন্য ২টি অপশন সম্পূর্ণ প্রস্তুত রাখা হয়েছে। আপনার Hostinger প্ল্যান অনুযায়ী যেকোনো ১টি ব্যবহার করুন:

---

## অপশন ১: Hostinger Shared / Business Web Hosting (`public_html`) — সবচেয়ে সহজ
আপনার যদি সাধারণ Hostinger ওয়েব হোস্টিং থাকে (যেখানে `File Manager -> public_html` আছে):

1. প্রোজেক্টের **`hostinger_website/`** ফোল্ডারের সব ফাইল (`index.html`, `.htaccess`, `api.php`, `config.php`, `assets/`) আপনার ডোমেইনের **`public_html/`** ফোল্ডারে আপলোড করুন।
2. `public_html/config.php` ফাইলটি এডিট করে নিচের যেকোনো **১টি Email OTP মেথড** সেট করুন:
   - **Gmail SMTP (সহজ):** আপনার Gmail-এ *2-Step Verification* চালু করে একটি **16-digit App Password** তৈরি করুন এবং `EMAIL_USER` ও `EMAIL_PASS`-এ বসান (`EMAIL_HOST = 'smtp.gmail.com'`, `EMAIL_PORT = 465`)।
   - **অথবা Google Apps Script (১০০% ফ্রি HTTPS Relay):** `GOOGLE_SCRIPT_EMAIL.gs` কোডটি `script.google.com`-এ Deploy (Anyone access) করে পাওয়া URL-টি `GOOGLE_SCRIPT_MAIL_URL`-এ দিন।
   - **অথবা Hostinger Business Email:** আপনার Hostinger hPanel থেকে বানানো ইমেইল (`support@yourdomain.com`) ব্যবহার করলে `EMAIL_HOST = 'smtp.hostinger.com'`, `EMAIL_PORT = 465` দিন।
3. `config.php`-তে `JWT_SECRET` বদলে একটি বড় র‍্যান্ডম কী দিন এবং `ADMIN_EMAIL` ও `ADMIN_PASSWORD` আপনার পছন্দমতো সেট করুন।
4. আপনার ডোমেইন ওপেন করলেই **V-Max Profit** ওয়েবসাইট লাইভ চলবে!

---

## অপশন ২: Hostinger Node.js App / Cloud / VPS (`backend/`)
আপনার প্ল্যানে **Node.js Web App** বা **VPS** থাকলে:

1. **`backend/`** ফোল্ডারের ফাইলগুলো আপলোড করুন।
2. `.env.example` থেকে `.env` তৈরি করে `EMAIL_USER`, `EMAIL_PASS` (Gmail App Password বা Hostinger SMTP), `JWT_SECRET`, `ADMIN_EMAIL`, `ADMIN_PASSWORD` বসান।
3. সার্ভার রান করুন:
   ```bash
   npm install
   npm start
   ```
4. Node.js নিজেই `backend/public/index.html` ওয়েবসাইট এবং `/api/*` ব্যাকএন্ড একসাথে সার্ভ করবে।
