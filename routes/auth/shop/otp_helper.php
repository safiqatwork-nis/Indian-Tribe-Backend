<?php
// Correct path: 3 levels up to reach 'config' from 'routes/auth/shop'
require_once __DIR__ . '/../../../config/db.php';
require_once __DIR__ . '/../../../config/mail.php';

if (!function_exists('sendOtp')) {
    function sendOtp($email, $name) {
        global $conn;

        // Generate 6 digit OTP
        $otp = rand(100000, 999999);
        $purpose = 'signup';
        $verified = 0;
        
        // Set expiry to 10 minutes from now
        $expires_at = date('Y-m-d H:i:s', strtotime('+10 minutes'));

        // Insert into DB
        $stmt = $conn->prepare("INSERT INTO email_otps (email, otp_code, purpose, verified, expires_at) VALUES (?, ?, ?, ?, ?)");
        if (!$stmt) {
            error_log("Prepare failed: " . $conn->error);
            return false;
        }
        $stmt->bind_param("sssis", $email, $otp, $purpose, $verified, $expires_at);
        
        if (!$stmt->execute()) {
            error_log("Execute failed: " . $stmt->error);
            return false;
        }

        // Send Email
        try {
            $mail = createMailer();
            $mail->addAddress($email, $name);
            $mail->isHTML(true);
            $mail->Subject = 'Your Verification Code - Indian Tribe';
            $mail->Body    = "
                <div style='font-family: Arial, sans-serif; padding: 20px; border: 1px solid #eee; border-radius: 10px;'>
                    <h2 style='color: #333;'>Verify Your Account</h2>
                    <p>Hello $name,</p>
                    <p>Thank you for registering with Indian Tribe.</p>
                    <p>Your OTP for account verification is:</p>
                    <h1 style='color: #000; letter-spacing: 5px;'>$otp</h1>
                    <p>This code is valid for 10 minutes.</p>
                    <p>If you did not request this, please ignore this email.</p>
                </div>
            ";
            
            $mail->send();
            return true;
        } catch (Exception $e) {
            error_log("Message could not be sent. Mailer Error: {$mail->ErrorInfo}");
            return false;
        }
    }
}

if (!function_exists('verifyOtp')) {
    function verifyOtp($email, $otp) {
        global $conn;
        
        $purpose = 'signup';
        $now = date('Y-m-d H:i:s');
        
        // Check if OTP exists, matches, is not expired, and is not already verified
        // We check verified=0 to ensure it hasn't been used yet
        $stmt = $conn->prepare("SELECT id FROM email_otps WHERE email = ? AND otp_code = ? AND purpose = ? AND verified = 0 AND expires_at > ? ORDER BY created_at DESC LIMIT 1");
        $stmt->bind_param("ssss", $email, $otp, $purpose, $now);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            $row = $result->fetch_assoc();
            $otp_id = $row['id'];
            
            // Mark OTP as verified
            $updateStmt = $conn->prepare("UPDATE email_otps SET verified = 1 WHERE id = ?");
            $updateStmt->bind_param("i", $otp_id);
            $updateStmt->execute();
            
            return true;
        }
        
        return false;
    }
}
?>
