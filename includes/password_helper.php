<?php
// includes/password_helper.php - Password generation, validation, and management functions

// Prevent direct access
if (!defined('BASE_PATH')) {
    require_once dirname(__DIR__) . '/config/config.php';
}

// ============================================
// PASSWORD GENERATION FUNCTIONS
// ============================================

if (!function_exists('generateTempPassword')) {
    function generateTempPassword($length = 12, $includeSpecialChars = true) {
        $lowercase = 'abcdefghijklmnopqrstuvwxyz';
        $uppercase = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $numbers   = '0123456789';
        $special   = '!@#$%^&*()_+-=';

        $chars = $lowercase . $uppercase . $numbers;
        if ($includeSpecialChars) {
            $chars .= $special;
        }

        $password  = '';
        $password .= $lowercase[random_int(0, strlen($lowercase) - 1)];
        $password .= $uppercase[random_int(0, strlen($uppercase) - 1)];
        $password .= $numbers[random_int(0, strlen($numbers) - 1)];
        if ($includeSpecialChars) {
            $password .= $special[random_int(0, strlen($special) - 1)];
        }

        for ($i = strlen($password); $i < $length; $i++) {
            $password .= $chars[random_int(0, strlen($chars) - 1)];
        }

        return str_shuffle($password);
    }
}

if (!function_exists('generateSecurePassword')) {
    function generateSecurePassword($length = 16) {
        $bytes    = random_bytes($length);
        $password = base64_encode($bytes);
        $password = str_replace(['+', '/', '='], '', $password);
        $password = substr($password, 0, $length);

        if (!preg_match('/[A-Z]/', $password) ||
            !preg_match('/[a-z]/', $password) ||
            !preg_match('/[0-9]/', $password)) {
            return generateSecurePassword($length);
        }

        return $password;
    }
}

if (!function_exists('generateMemorablePassword')) {
    function generateMemorablePassword($wordCount = 3) {
        $words = [
            'Happy', 'Sunny', 'Bright', 'Clear', 'Mighty', 'Great', 'Swift', 'Brave',
            'Calm', 'Wise', 'Kind', 'Bold', 'Eager', 'Fair', 'Just', 'Noble',
            'Ocean', 'Forest', 'Mountain', 'River', 'Star', 'Moon', 'Sun', 'Cloud',
            'Tiger', 'Eagle', 'Lion', 'Wolf', 'Hawk', 'Dove', 'Owl', 'Fox',
            'Autumn', 'Spring', 'Summer', 'Winter', 'Golden', 'Silver', 'Crystal', 'Diamond',
            'Thunder', 'Lightning', 'Storm', 'Breeze', 'Flame', 'Spark', 'Glow', 'Radiant'
        ];

        $separators = ['-', '_', '.', '!', '@', '#'];

        $password = '';
        for ($i = 0; $i < $wordCount; $i++) {
            $password .= $words[array_rand($words)];
            if ($i < $wordCount - 1) {
                $password .= $separators[array_rand($separators)];
            }
        }

        $password .= rand(10, 99);
        return $password;
    }
}

// ============================================
// PASSWORD VALIDATION FUNCTIONS
// ============================================

if (!function_exists('validatePasswordStrength')) {
    function validatePasswordStrength($password, $minLength = PASSWORD_MIN_LENGTH) {
        $errors = [];

        if (strlen($password) < $minLength) {
            $errors[] = "Password must be at least {$minLength} characters long.";
        }

        if (!preg_match('/[A-Z]/', $password)) {
            $errors[] = "Password must contain at least one uppercase letter.";
        }

        if (!preg_match('/[a-z]/', $password)) {
            $errors[] = "Password must contain at least one lowercase letter.";
        }

        if (!preg_match('/[0-9]/', $password)) {
            $errors[] = "Password must contain at least one number.";
        }

        if (!preg_match('/[^a-zA-Z0-9]/', $password)) {
            $errors[] = "Password should contain at least one special character (!@#$%^&* etc.).";
        }

        $commonPatterns = [
            '123456', 'password', '12345678', 'qwerty', 'abc123',
            'admin', 'letmein', 'welcome', 'monkey', 'dragon'
        ];
        foreach ($commonPatterns as $pattern) {
            if (strtolower($password) === $pattern) {
                $errors[] = "Password is too common. Please choose a stronger password.";
                break;
            }
        }

        if (preg_match('/(.)\1{2,}/', $password)) {
            $errors[] = "Password contains too many repeating characters.";
        }

        $sequences = ['abcdefghijklmnopqrstuvwxyz', '0123456789', 'qwertyuiop', 'asdfghjkl', 'zxcvbnm'];
        foreach ($sequences as $seq) {
            for ($i = 0; $i < strlen($seq) - 2; $i++) {
                $sub = substr($seq, $i, 3);
                if (strpos(strtolower($password), $sub) !== false) {
                    $errors[] = "Password contains sequential characters.";
                    break 2;
                }
            }
        }

        return [
            'valid'  => empty($errors),
            'errors' => $errors,
            'score'  => calculatePasswordScore($password)
        ];
    }
}

if (!function_exists('calculatePasswordScore')) {
    function calculatePasswordScore($password) {
        $score = 0;

        $length = strlen($password);
        if ($length >= 8)  $score += 10;
        if ($length >= 10) $score += 10;
        if ($length >= 12) $score += 10;
        if ($length >= 16) $score += 10;

        if (preg_match('/[a-z]/', $password))       $score += 10;
        if (preg_match('/[A-Z]/', $password))       $score += 10;
        if (preg_match('/[0-9]/', $password))       $score += 10;
        if (preg_match('/[^a-zA-Z0-9]/', $password)) $score += 15;

        $commonPatterns = ['123456', 'password', 'qwerty', 'abc123', 'admin', 'letmein'];
        $isCommon = false;
        foreach ($commonPatterns as $pattern) {
            if (strtolower($password) === $pattern) {
                $isCommon = true;
                break;
            }
        }
        if (!$isCommon) $score += 10;

        if (!preg_match('/(.)\1{2,}/', $password)) $score += 5;

        $sequences = ['abcdefghijklmnopqrstuvwxyz', '0123456789', 'qwertyuiop', 'asdfghjkl'];
        $hasSequence = false;
        foreach ($sequences as $seq) {
            for ($i = 0; $i < strlen($seq) - 2; $i++) {
                $sub = substr($seq, $i, 3);
                if (strpos(strtolower($password), $sub) !== false) {
                    $hasSequence = true;
                    break 2;
                }
            }
        }
        if (!$hasSequence) $score += 10;

        return min($score, 100);
    }
}

if (!function_exists('getPasswordStrengthLabel')) {
    function getPasswordStrengthLabel($score) {
        if ($score < 30) {
            return ['label' => 'Very Weak', 'color' => '#D08770', 'class' => 'danger'];
        } elseif ($score < 50) {
            return ['label' => 'Weak', 'color' => '#E4B75B', 'class' => 'warning'];
        } elseif ($score < 70) {
            return ['label' => 'Fair', 'color' => '#E4B75B', 'class' => 'warning'];
        } elseif ($score < 85) {
            return ['label' => 'Good', 'color' => '#7FB69E', 'class' => 'success'];
        } else {
            return ['label' => 'Strong', 'color' => '#4F9A94', 'class' => 'success'];
        }
    }
}

// ============================================
// PASSWORD HASHING FUNCTIONS
// ============================================

if (!function_exists('hashPassword')) {
    function hashPassword($password) {
        return password_hash($password, PASSWORD_DEFAULT);
    }
}

if (!function_exists('verifyPassword')) {
    function verifyPassword($password, $hash) {
        return password_verify($password, $hash);
    }
}

if (!function_exists('needsRehash')) {
    function needsRehash($hash) {
        return password_needs_rehash($hash, PASSWORD_DEFAULT);
    }
}

// ============================================
// PASSWORD RESET FUNCTIONS
// ============================================

if (!function_exists('generateResetToken')) {
    function generateResetToken($userId, $expiryMinutes = 15) {
        try {
            dbDelete('password_resets', 'user_id = ?', [$userId]);

            do {
                $token = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $existing = dbFetchValue(
                    'SELECT reset_id FROM password_resets WHERE token = ? LIMIT 1',
                    [$token]
                );
            } while ($existing);

            $expiresAt = date('Y-m-d H:i:s', strtotime("+{$expiryMinutes} minutes"));

            dbInsert('password_resets', [
                'user_id'    => $userId,
                'token'      => $token,
                'expires_at' => $expiresAt,
                'created_at' => date('Y-m-d H:i:s')
            ]);

            dbDelete('password_resets', 'user_id = ? AND created_at < DATE_SUB(NOW(), INTERVAL ? DAY)', [$userId, 7]);

            return $token;

        } catch (Exception $e) {
            error_log("Error generating reset token: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('validateResetToken')) {
    function validateResetToken($token) {
        try {
            $result = dbFetchOne(
                "SELECT pr.user_id, pr.token, u.email, u.role
                 FROM password_resets pr
                 JOIN users u ON pr.user_id = u.user_id
                 WHERE pr.token = ? AND pr.expires_at > NOW() AND u.is_deleted = 0 AND u.status = 'active'
                 ORDER BY pr.created_at DESC LIMIT 1",
                [$token]
            );

            return $result ?: false;

        } catch (Exception $e) {
            error_log("Error validating reset token: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('consumeResetToken')) {
    function consumeResetToken($token) {
        try {
            return dbDelete('password_resets', 'token = ?', [$token]);
        } catch (Exception $e) {
            error_log("Error consuming reset token: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('completePasswordReset')) {
    function completePasswordReset($token, $newPassword) {
        $strength = validatePasswordStrength($newPassword);
        if (!$strength['valid']) {
            return ['success' => false, 'message' => implode(' ', $strength['errors']), 'errors' => $strength['errors']];
        }

        try {
            db()->beginTransaction();
            $reset = dbFetchOne(
                "SELECT pr.user_id FROM password_resets pr
                 JOIN users u ON u.user_id = pr.user_id
                 WHERE pr.token = ? AND pr.expires_at > NOW()
                   AND u.is_deleted = 0 AND u.status = 'active'
                 ORDER BY pr.created_at DESC LIMIT 1 FOR UPDATE",
                [$token]
            );
            if (!$reset) {
                db()->rollBack();
                return ['success' => false, 'message' => 'This reset link is invalid or has expired.'];
            }

            $userId = (int)$reset['user_id'];
            dbUpdate('users', [
                'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                'force_password_change' => 0,
            ], 'user_id = ?', [$userId]);
            dbDelete('password_resets', 'user_id = ?', [$userId]);
            logAction($userId, 'reset_password', 'user', $userId, 'Password reset using email link');
            db()->commit();

            return ['success' => true, 'message' => 'Password reset successfully. You can now sign in.'];
        } catch (Throwable $error) {
            if (db()->getConnection()->inTransaction()) db()->rollBack();
            error_log('Password reset failed: ' . $error->getMessage());
            return ['success' => false, 'message' => 'Password could not be reset. Please request a new link.'];
        }
    }
}

if (!function_exists('cleanExpiredResetTokens')) {
    function cleanExpiredResetTokens() {
        try {
            $stmt = db()->prepare("DELETE FROM password_resets WHERE expires_at < NOW()");
            $stmt->execute();
            return $stmt->rowCount();
        } catch (Exception $e) {
            error_log("Error cleaning expired tokens: " . $e->getMessage());
            return 0;
        }
    }
}

// ============================================
// PASSWORD CHANGE FUNCTIONS
// ============================================

if (!function_exists('changeUserPasswordSecure')) {
    function changeUserPasswordSecure($userId, $newPassword, $forceChange = false) {
        try {
            $hashedPassword = hashPassword($newPassword);

            $result = dbUpdate(
                'users',
                [
                    'password_hash'         => $hashedPassword,
                    'force_password_change' => $forceChange ? 1 : 0
                ],
                'user_id = ? AND is_deleted = 0',
                [$userId]
            );

            if ($result) {
                if (function_exists('logAction')) {
                    $actorId = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : $userId;
                    logAction(
                        $actorId,
                        'changed_password',
                        'user',
                        $userId,
                        'Password changed successfully'
                    );
                }

                dbDelete('password_resets', 'user_id = ?', [$userId]);
                dbDelete('user_tokens', 'user_id = ?', [$userId]);

                error_log("Password changed for user ID: $userId");
            }

            return $result;

        } catch (Exception $e) {
            error_log("Error changing password: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('resetUserPassword')) {
    function resetUserPassword($userId, $adminId) {
        try {
            $user = dbFetchOne(
                "SELECT email, role FROM users WHERE user_id = ? AND is_deleted = 0 AND status = 'active'",
                [$userId]
            );

            if (!$user) {
                error_log("User not found for password reset: $userId");
                return false;
            }

            $newPassword = generateTempPassword(12, true);
            $hashedPassword = hashPassword($newPassword);

            $result = dbUpdate(
                'users',
                [
                    'password_hash'         => $hashedPassword,
                    'force_password_change' => 1
                ],
                'user_id = ?',
                [$userId]
            );

            if ($result) {
                if (function_exists('logAction')) {
                    logAction(
                        $adminId,
                        'reset_user_password',
                        'user',
                        $userId,
                        "Password reset by admin ID: $adminId"
                    );
                }

                dbDelete('password_resets', 'user_id = ?', [$userId]);
                dbDelete('user_tokens', 'user_id = ?', [$userId]);

                error_log("Password reset for user ID: $userId by admin: $adminId");

                return [
                    'new_password' => $newPassword,
                    'user_email'   => $user['email'],
                    'user_role'    => $user['role']
                ];
            }

            return false;

        } catch (Exception $e) {
            error_log("Error resetting password: " . $e->getMessage());
            return false;
        }
    }
}

// ============================================
// PASSWORD POLICY FUNCTIONS
// ============================================

if (!function_exists('getPasswordPolicy')) {
    function getPasswordPolicy() {
        return [
            'min_length'          => PASSWORD_MIN_LENGTH,
            'max_length'          => PASSWORD_MAX_LENGTH,
            'require_uppercase'   => true,
            'require_lowercase'   => true,
            'require_numbers'     => true,
            'require_special'     => true,
            'prevent_common'      => true,
            'prevent_repeating'   => true,
            'prevent_sequential'  => true
        ];
    }
}

if (!function_exists('getPasswordPolicyText')) {
    function getPasswordPolicyText() {
        $policy = getPasswordPolicy();
        $requirements = [];

        $requirements[] = "Minimum {$policy['min_length']} characters";
        if ($policy['require_uppercase']) $requirements[] = "At least one uppercase letter";
        if ($policy['require_lowercase']) $requirements[] = "At least one lowercase letter";
        if ($policy['require_numbers'])   $requirements[] = "At least one number";
        if ($policy['require_special'])   $requirements[] = "At least one special character";
        if ($policy['prevent_common'])    $requirements[] = "Should not be a common password";
        if ($policy['prevent_repeating']) $requirements[] = "Should not contain repeating characters";
        if ($policy['prevent_sequential']) $requirements[] = "Should not contain sequential characters";

        return implode(' • ', $requirements);
    }
}

// ============================================
// END OF PASSWORD HELPER
// ============================================
?>