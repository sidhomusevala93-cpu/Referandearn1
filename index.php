<?php
// Bot configuration
$botToken = getenv('BOT_TOKEN') ?: 'Place_Your_Token_Here';
define('BOT_TOKEN', $botToken);
define('API_URL', 'https://api.telegram.org/bot' . BOT_TOKEN . '/');
define('USERS_FILE', 'users.json');
define('ERROR_LOG', 'error.log');

// Ensure data files exist and have proper permissions
initializeDataFiles();

// Error logging
function logError($message) {
    $timestamp = date('Y-m-d H:i:s');
    file_put_contents(ERROR_LOG, "[$timestamp] $message\n", FILE_APPEND);
    error_log($message); // Also log to system
}

// Initialize data files
function initializeDataFiles() {
    try {
        if (!file_exists(USERS_FILE)) {
            file_put_contents(USERS_FILE, json_encode([]));
            chmod(USERS_FILE, 0664);
        }
        if (!file_exists(ERROR_LOG)) {
            file_put_contents(ERROR_LOG, '');
            chmod(ERROR_LOG, 0664);
        }
    } catch (Exception $e) {
        error_log("Data file initialization failed: " . $e->getMessage());
    }
}

// Data management
function loadUsers() {
    try {
        if (!file_exists(USERS_FILE)) {
            file_put_contents(USERS_FILE, json_encode([]));
        }
        $data = file_get_contents(USERS_FILE);
        return json_decode($data, true) ?: [];
    } catch (Exception $e) {
        logError("Load users failed: " . $e->getMessage());
        return [];
    }
}

function saveUsers($users) {
    try {
        $result = file_put_contents(USERS_FILE, json_encode($users, JSON_PRETTY_PRINT));
        if ($result === false) {
            throw new Exception("Failed to write to users file");
        }
        return true;
    } catch (Exception $e) {
        logError("Save users failed: " . $e->getMessage());
        return false;
    }
}

// Set webhook
function setWebhook($url) {
    try {
        $response = file_get_contents(API_URL . 'setWebhook?url=' . urlencode($url));
        logError("Webhook set: " . $response);
        return $response;
    } catch (Exception $e) {
        logError("Set webhook failed: " . $e->getMessage());
        return false;
    }
}

// Delete webhook
function deleteWebhook() {
    try {
        $response = file_get_contents(API_URL . 'deleteWebhook');
        logError("Webhook deleted: " . $response);
        return $response;
    } catch (Exception $e) {
        logError("Delete webhook failed: " . $e->getMessage());
        return false;
    }
}

// Send message to Telegram
function sendMessage($chat_id, $text, $keyboard = null) {
    try {
        $params = [
            'chat_id' => $chat_id,
            'text' => $text,
            'parse_mode' => 'HTML'
        ];
        
        if ($keyboard) {
            $params['reply_markup'] = json_encode([
                'inline_keyboard' => $keyboard
            ]);
        }
        
        $options = [
            'http' => [
                'method' => 'POST',
                'header' => 'Content-Type: application/json',
                'content' => json_encode($params)
            ]
        ];
        
        $context = stream_context_create($options);
        $url = API_URL . 'sendMessage';
        $result = file_get_contents($url, false, $context);
        
        if ($result === false) {
            throw new Exception("HTTP request failed");
        }
        
        return true;
    } catch (Exception $e) {
        logError("Send message failed: " . $e->getMessage());
        return false;
    }
}

// Edit message text
function editMessageText($chat_id, $message_id, $text, $keyboard = null) {
    try {
        $params = [
            'chat_id' => $chat_id,
            'message_id' => $message_id,
            'text' => $text,
            'parse_mode' => 'HTML'
        ];
        
        if ($keyboard) {
            $params['reply_markup'] = json_encode([
                'inline_keyboard' => $keyboard
            ]);
        }
        
        $options = [
            'http' => [
                'method' => 'POST',
                'header' => 'Content-Type: application/json',
                'content' => json_encode($params)
            ]
        ];
        
        $context = stream_context_create($options);
        $url = API_URL . 'editMessageText';
        $result = file_get_contents($url, false, $context);
        
        return true;
    } catch (Exception $e) {
        logError("Edit message failed: " . $e->getMessage());
        return false;
    }
}

// Answer callback query
function answerCallbackQuery($callback_query_id, $text = '') {
    try {
        $params = [
            'callback_query_id' => $callback_query_id
        ];
        
        if (!empty($text)) {
            $params['text'] = $text;
        }
        
        $options = [
            'http' => [
                'method' => 'POST',
                'header' => 'Content-Type: application/json',
                'content' => json_encode($params)
            ]
        ];
        
        $context = stream_context_create($options);
        file_get_contents(API_URL . 'answerCallbackQuery', false, $context);
        return true;
    } catch (Exception $e) {
        logError("Answer callback failed: " . $e->getMessage());
        return false;
    }
}

// Main keyboard
function getMainKeyboard() {
    return [
        [['text' => '💰 Earn', 'callback_data' => 'earn'], ['text' => '💳 Balance', 'callback_data' => 'balance']],
        [['text' => '🏆 Leaderboard', 'callback_data' => 'leaderboard'], ['text' => '👥 Referrals', 'callback_data' => 'referrals']],
        [['text' => '🏧 Withdraw', 'callback_data' => 'withdraw'], ['text' => '❓ Help', 'callback_data' => 'help']]
    ];
}

// Process incoming update
function processUpdate($update) {
    $users = loadUsers();
    
    if (isset($update['message'])) {
        $message = $update['message'];
        $chat_id = $message['chat']['id'];
        $text = trim($message['text'] ?? '');
        $message_id = $message['message_id'];
        
        // Create new user if doesn't exist
        if (!isset($users[$chat_id])) {
            $users[$chat_id] = [
                'balance' => 0,
                'last_earn' => 0,
                'referrals' => 0,
                'ref_code' => substr(md5($chat_id . time()), 0, 8),
                'referred_by' => null
            ];
            saveUsers($users);
        }
        
        if (strpos($text, '/start') === 0) {
            $parts = explode(' ', $text);
            $ref = $parts[1] ?? null;
            
            if ($ref && !$users[$chat_id]['referred_by']) {
                foreach ($users as $id => $user) {
                    if (isset($user['ref_code']) && $user['ref_code'] === $ref && $id != $chat_id) {
                        $users[$chat_id]['referred_by'] = $id;
                        $users[$id]['referrals'] = ($users[$id]['referrals'] ?? 0) + 1;
                        $users[$id]['balance'] = ($users[$id]['balance'] ?? 0) + 50; // Referral bonus
                        sendMessage($id, "🎉 New referral! +50 points bonus!");
                        saveUsers($users);
                        break;
                    }
                }
            }
            
            $user_ref_code = $users[$chat_id]['ref_code'];
            $msg = "Welcome to Earning Bot!\n\nEarn points, invite friends, and withdraw your earnings!\n\nYour referral code: <b>{$user_ref_code}</b>\n\nUse the buttons below to get started!";
            sendMessage($chat_id, $msg, getMainKeyboard());
        } elseif ($text === '/balance') {
            $balance = $users[$chat_id]['balance'] ?? 0;
            $referrals = $users[$chat_id]['referrals'] ?? 0;
            $msg = "💳 Your Balance\n\nPoints: {$balance}\nReferrals: {$referrals}";
            sendMessage($chat_id, $msg, getMainKeyboard());
        } elseif ($text === '/help') {
            $msg = "❓ Help Guide\n\n💰 <b>Earn</b>: Get 10 points every minute\n👥 <b>Refer</b>: Earn 50 points for each referral\n🏆 <b>Leaderboard</b>: Check top earners\n🏧 <b>Withdraw</b>: Minimum 100 points required\n\nUse the buttons below to navigate!";
            sendMessage($chat_id, $msg, getMainKeyboard());
        }
        
    } elseif (isset($update['callback_query'])) {
        $callback_query = $update['callback_query'];
        $chat_id = $callback_query['message']['chat']['id'];
        $data = $callback_query['data'];
        $callback_query_id = $callback_query['id'];
        $message_id = $callback_query['message']['message_id'];
        
        // Answer callback query first
        answerCallbackQuery($callback_query_id);
        
        // Ensure user exists
        if (!isset($users[$chat_id])) {
            $users[$chat_id] = [
                'balance' => 0,
                'last_earn' => 0,
                'referrals' => 0,
                'ref_code' => substr(md5($chat_id . time()), 0, 8),
                'referred_by' => null
            ];
        }
        
        switch ($data) {
            case 'earn':
                $last_earn = $users[$chat_id]['last_earn'] ?? 0;
                $time_diff = time() - $last_earn;
                if ($time_diff < 60) {
                    $remaining = 60 - $time_diff;
                    $msg = "⏳ Please wait {$remaining} seconds before earning again!";
                    editMessageText($chat_id, $message_id, $msg, getMainKeyboard());
                } else {
                    $earn = 10;
                    $users[$chat_id]['balance'] = ($users[$chat_id]['balance'] ?? 0) + $earn;
                    $users[$chat_id]['last_earn'] = time();
                    $new_balance = $users[$chat_id]['balance'];
                    $msg = "✅ You earned {$earn} points!\n\nNew balance: {$new_balance}";
                    saveUsers($users);
                    editMessageText($chat_id, $message_id, $msg, getMainKeyboard());
                }
                break;
                
            case 'balance':
                $balance = $users[$chat_id]['balance'] ?? 0;
                $referrals = $users[$chat_id]['referrals'] ?? 0;
                $msg = "💳 Your Balance\n\nPoints: {$balance}\nReferrals: {$referrals}";
                editMessageText($chat_id, $message_id, $msg, getMainKeyboard());
                break;
                
            case 'leaderboard':
                if (empty($users)) {
                    $msg = "🏆 Top Earners\n\nNo users yet! Be the first to earn points!";
                } else {
                    $sorted_users = [];
                    foreach ($users as $id => $user_data) {
                        $sorted_users[$id] = $user_data['balance'] ?? 0;
                    }
                    arsort($sorted_users);
                    $top_users = array_slice($sorted_users, 0, 5, true);
                    
                    $msg = "🏆 Top Earners\n\n";
                    $i = 1;
                    foreach ($top_users as $user_id => $balance) {
                        $short_id = substr($user_id, -4);
                        $msg .= "{$i}. User ...{$short_id}: {$balance} points\n";
                        $i++;
                    }
                }
                editMessageText($chat_id, $message_id, $msg, getMainKeyboard());
                break;
                
            case 'referrals':
                $ref_code = $users[$chat_id]['ref_code'] ?? 'N/A';
                $referrals_count = $users[$chat_id]['referrals'] ?? 0;
                $bot_username = explode(':', BOT_TOKEN)[0];
                $invite_link = "https://t.me/{$bot_username}?start={$ref_code}";
                
                $msg = "👥 Referral System\n\n";
                $msg .= "Your referral code: <b>{$ref_code}</b>\n";
                $msg .= "Total referrals: <b>{$referrals_count}</b>\n\n";
                $msg .= "Invite your friends using this link:\n";
                $msg .= "<code>{$invite_link}</code>\n\n";
                $msg .= "🎉 <b>50 points</b> bonus for each successful referral!";
                
                editMessageText($chat_id, $message_id, $msg, getMainKeyboard());
                break;
                
            case 'withdraw':
                $min_withdraw = 100;
                $balance = $users[$chat_id]['balance'] ?? 0;
                
                if ($balance < $min_withdraw) {
                    $needed = $min_withdraw - $balance;
                    $msg = "🏧 Withdrawal\n\n";
                    $msg .= "Minimum withdrawal: <b>{$min_withdraw} points</b>\n";
                    $msg .= "Your current balance: <b>{$balance} points</b>\n";
                    $msg .= "You need <b>{$needed} more points</b> to withdraw!\n\n";
                    $msg .= "Keep earning and referring friends! 💪";
                } else {
                    $amount = $balance;
                    $users[$chat_id]['balance'] = 0;
                    $msg = "🏧 Withdrawal Requested!\n\n";
                    $msg .= "Amount: <b>{$amount} points</b>\n";
                    $msg .= "Your withdrawal request has been received!\n\n";
                    $msg .= "Our team will process it within 24 hours.\n";
                    $msg .= "Thank you for using our bot! 💰";
                    saveUsers($users);
                }
                editMessageText($chat_id, $message_id, $msg, getMainKeyboard());
                break;
                
            case 'help':
                $msg = "❓ Help Guide\n\n";
                $msg .= "💰 <b>Earn</b>: Get 10 points every minute\n";
                $msg .= "👥 <b>Refer</b>: Earn 50 points for each referral\n";
                $msg .= "🏆 <b>Leaderboard</b>: Check top earners\n";
                $msg .= "🏧 <b>Withdraw</b>: Minimum 100 points required\n\n";
                $msg .= "Use the buttons below to navigate and start earning!";
                editMessageText($chat_id, $message_id, $msg, getMainKeyboard());
                break;
                
            default:
                $msg = "Unknown command. Please use the buttons below.";
                editMessageText($chat_id, $message_id, $msg, getMainKeyboard());
        }
    }
}

// Handle webhook
function handleWebhook() {
    $input = file_get_contents('php://input');
    $update = json_decode($input, true);
    
    if ($update) {
        processUpdate($update);
    }
    
    // Return OK to Telegram
    header('Content-Type: application/json');
    echo json_encode(['status' => 'ok']);
}

// Get bot info
function getBotInfo() {
    try {
        $response = file_get_contents(API_URL . 'getMe');
        return json_decode($response, true);
    } catch (Exception $e) {
        logError("Get bot info failed: " . $e->getMessage());
        return false;
    }
}

// Route requests
$request_uri = $_SERVER['REQUEST_URI'] ?? '';
$request_method = $_SERVER['REQUEST_METHOD'] ?? '';

if ($request_method === 'POST') {
    // Handle webhook
    handleWebhook();
} elseif ($request_method === 'GET') {
    // Handle setup and info pages
    if (strpos($request_uri, '/set-webhook') !== false) {
        $webhook_url = "https://" . $_SERVER['HTTP_HOST'] . "/";
        $result = setWebhook($webhook_url);
        echo "<h1>Webhook Setup</h1>";
        echo "<p>Webhook URL: " . htmlspecialchars($webhook_url) . "</p>";
        echo "<p>Result: " . htmlspecialchars($result) . "</p>";
        
        // Test bot connection
        $bot_info = getBotInfo();
        if ($bot_info && $bot_info['ok']) {
            echo "<p>Bot Info: Connected as @" . htmlspecialchars($bot_info['result']['username']) . "</p>";
        } else {
            echo "<p>Bot Info: Failed to connect - check BOT_TOKEN</p>";
        }
        
    } elseif (strpos($request_uri, '/delete-webhook') !== false) {
        $result = deleteWebhook();
        echo "<h1>Webhook Removal</h1>";
        echo "<p>Result: " . htmlspecialchars($result) . "</p>";
        
    } elseif (strpos($request_uri, '/info') !== false) {
        echo "<h1>Telegram Bot Status</h1>";
        echo "<p><strong>Bot Status:</strong> " . (BOT_TOKEN ? "Active" : "Inactive") . "</p>";
        echo "<p><strong>Users File:</strong> " . (file_exists(USERS_FILE) ? "Exists (" . filesize(USERS_FILE) . " bytes)" : "Missing") . "</p>";
        echo "<p><strong>Error Log:</strong> " . (file_exists(ERROR_LOG) ? "Exists (" . filesize(ERROR_LOG) . " bytes)" : "Missing") . "</p>";
        echo "<p><strong>Server Time:</strong> " . date('Y-m-d H:i:s') . "</p>";
        
        // Show recent errors
        if (file_exists(ERROR_LOG) && filesize(ERROR_LOG) > 0) {
            echo "<h2>Recent Errors</h2>";
            $errors = file_get_contents(ERROR_LOG);
            echo "<pre>" . htmlspecialchars($errors) . "</pre>";
        }
        
    } elseif (strpos($request_uri, '/stats') !== false) {
        $users = loadUsers();
        $total_users = count($users);
        $total_balance = 0;
        foreach ($users as $user) {
            $total_balance += $user['balance'] ?? 0;
        }
        
        echo "<h1>Bot Statistics</h1>";
        echo "<p><strong>Total Users:</strong> {$total_users}</p>";
        echo "<p><strong>Total Points in Circulation:</strong> {$total_balance}</p>";
        echo "<p><strong>Active Webhook:</strong> " . (BOT_TOKEN ? "Yes" : "No") . "</p>";
        
    } else {
        echo "<h1>Telegram Bot Webhook Endpoint</h1>";
        echo "<p>This is a Telegram bot webhook endpoint.</p>";
        echo "<p>Available endpoints:</p>";
        echo "<ul>";
        echo "<li><a href='/set-webhook'>/set-webhook</a> - Set webhook URL</li>";
        echo "<li><a href='/delete-webhook'>/delete-webhook</a> - Remove webhook</li>";
        echo "<li><a href='/info'>/info</a> - Bot information</li>";
        echo "<li><a href='/stats'>/stats</a> - Bot statistics</li>";
        echo "</ul>";
        echo "<p>Bot Token: " . (BOT_TOKEN ? "Set" : "Not set") . "</p>";
    }
}

// Log script execution for debugging
logError("Script accessed: " . $request_method . " " . $request_uri);

?>