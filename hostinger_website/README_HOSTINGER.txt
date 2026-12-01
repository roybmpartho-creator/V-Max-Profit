V-Max Profit — Hostinger Upload Guide (public_html)
===================================================

1. Hostinger hPanel -> Websites -> File Manager -> public_html এ যান।
2. এই hostinger_website ফোল্ডারের ভেতরের সব ফাইল এবং ফোল্ডার সরাসরি public_html/ এ আপলোড করুন:
   - index.html
   - api.php
   - config.php
   - .htaccess
   - assets/ (ভেতরে vmax-logo.jpg ও vmax-hero-3d.jpg)
   - data/ (ভেতরে .htaccess; ফোল্ডার পারমিশন 755 বা 775 রাখুন)

3. অটোমেটিক Gmail OTP সেটআপ (একবার সেট করলেই প্রতিটি ইউজার অটোমেটিক Gmail-এ কোড পাবেন):
   - Hostinger-এর বিল্ট-ইন PHP mailer ইতিমধ্যেই ব্যাকআপ হিসেবে চালু আছে, তবে সবার Gmail Inbox-এ ১০০% নিশ্চিতভাবে OTP পৌঁছাতে নিচের যেকোনো একটি একবার সেট করুন:
     a) সবচেয়ে সহজ উপায়: আপনার Gmail-এ 2-Step Verification অন করে App Passwords থেকে 16-digit App Password বানান এবং config.php তে EMAIL_USER ও EMAIL_PASS বসান।
     b) বিকল্প (কোনো App Password ছাড়াই): GOOGLE_SCRIPT_EMAIL.gs কোডটি https://script.google.com এ Deploy (Anyone) করে URL টি config.php তে GOOGLE_SCRIPT_MAIL_URL এ বসান।

4. Admin প্যানেলে ঢোকার জন্য config.php তে ADMIN_EMAIL ও ADMIN_PASSWORD সেট করুন।
5. আপনার ডোমেইন ভিজিট করুন — নতুন রেজিস্ট্রেশনে অটোমেটিক Gmail OTP ও BEP20 Auto-Deposit চালু হয়ে যাবে!
