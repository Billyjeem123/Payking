<?php

namespace App\Http\Controllers\v1\Admin;

use App\Helpers\Utility;
use App\Http\Controllers\Controller;
use App\Http\Requests\BroadcastMessageRequest;
use App\Jobs\SendBroadcastPushJob;
use App\Models\User;
use App\Services\FirebaseCredentialsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PushNotificationController extends Controller
{
    /**
     * Show dynamic Push Notification / Firebase credentials settings page.
     */
    public function settings(FirebaseCredentialsService $credentials)
    {
        $status = $credentials->getStatusSummary();
        $activeDeviceCount = User::whereNotNull('device_token')
            ->where('device_token', '!=', '')
            ->count();

        return view('dashboard.notifications.push_settings', compact('status', 'activeDeviceCount'));
    }

    /**
     * Upload and encrypt Firebase service account JSON (and/or update public VAPID key).
     */
    public function saveSettings(Request $request, FirebaseCredentialsService $credentials)
    {
        $validated = $request->validate([
            'firebase_json'      => ['nullable', 'file', 'max:256'],
            'firebase_vapid_key' => ['nullable', 'string', 'max:255'],
        ]);

        if (!$request->hasFile('firebase_json') && !$request->filled('firebase_vapid_key')) {
            return back()->with('error', 'Please upload a firebase.json file or enter a VAPID key to update.');
        }

        try {
            if ($request->hasFile('firebase_json')) {
                $file = $request->file('firebase_json');
                $ext  = strtolower((string) $file->getClientOriginalExtension());
                if ($ext !== 'json') {
                    return back()->with('error', 'Please upload a valid .json Firebase service account file.');
                }

                $rawJson = (string) $file->get();
                $meta    = $credentials->saveFromJson($rawJson, $validated['firebase_vapid_key'] ?? null);

                return back()->with(
                    'success',
                    "Firebase credentials encrypted and synced for project [{$meta['project_id']}] ({$meta['client_email']})."
                );
            }

            $credentials->saveVapidKey($validated['firebase_vapid_key'] ?? null);

            return back()->with('success', 'Web Push VAPID key updated successfully.');
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Failed saving Firebase push settings: ' . $e->getMessage());
            return back()->with('error', 'Unable to save Firebase credentials. Please verify the JSON file and try again.');
        }
    }

    /**
     * Remove DB-stored encrypted Firebase credentials (reverts to env/file fallback).
     */
    public function deleteSettings(FirebaseCredentialsService $credentials)
    {
        $credentials->clear();

        return back()->with('success', 'Stored Firebase credentials removed from database.');
    }

    /**
     * Admin-authenticated helper to optionally update a user's device_token and send a live test push.
     */
    public function sendTestPush(Request $request, \App\Services\FCMService $fcmService)
    {
        $validated = $request->validate([
            'user_id'      => ['required', 'integer', 'exists:users,id'],
            'device_token' => ['nullable', 'string', 'max:512'],
            'title'        => ['nullable', 'string', 'max:120'],
            'message'      => ['nullable', 'string', 'max:300'],
        ]);

        $user = User::findOrFail($validated['user_id']);

        if (!empty($validated['device_token'])) {
            $user->forceFill(['device_token' => trim($validated['device_token'])])->save();
        }

        $result = $fcmService->sendToUser(
            $user,
            $validated['title'] ?: 'Test Push Alert',
            $validated['message'] ?: 'Push notifications are live on ReonCash!',
            ['category' => 'transaction', 'type' => 'admin_test']
        );

        if ($result['success'] ?? false) {
            return back()->with('success', "Test push delivered to User #{$user->id} ({$user->email}).");
        }

        return back()->with('error', "Test push failed for User #{$user->id}: " . ($result['message'] ?? 'Unknown error'));
    }

    /**
     * Queue a scalable multicast broadcast push notification to users.
     */
    public function sendBroadcast(BroadcastMessageRequest $request)
    {
        try {
            $validated     = $request->validated();
            $recipientType = (string) $validated['recipient_type'];
            $specificUsers = array_values((array) ($validated['specific_users'] ?? []));

            // Count only users who actually have a registered push device token (O(1) memory)
            $reachableQuery = User::query()
                ->whereNotNull('device_token')
                ->where('device_token', '!=', '');

            if ($recipientType === 'specific') {
                $reachableQuery->whereIn('id', $specificUsers);
            }

            $reachableCount = $reachableQuery->count();

            if ($reachableCount === 0) {
                return back()->with('error', 'No recipients with registered push devices were found.');
            }

            SendBroadcastPushJob::dispatch(
                $recipientType,
                $specificUsers,
                (string) $validated['announcement_title'],
                (string) $validated['announcement_message'],
                [
                    'category' => 'general',
                    'priority' => $validated['priority'] ?? 'high',
                ]
            );

            return back()->with('success', "Announcement queued for delivery to {$reachableCount} user(s)!");

        } catch (\Exception $e) {
            Log::error('Broadcast message failed: ' . $e->getMessage());
            return back()->with('error', 'An error occurred while sending the announcement. Please try again.');
        }
    }

    /**
     * Get users for API endpoints (for dynamic loading)
     */
    public function getUsers(Request $request)
    {
        try {
            $type = $request->get('type', 'all');
            $search = $request->get('search', '');

            $query = User::query();

            // Add search functionality
            if (!empty($search)) {
                $query->where(function($q) use ($search) {
                    $q->where('first_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            }

            $limit = min(500, max(1, (int) $request->get('limit', 100)));

            switch ($type) {
                case 'all':
                    $users = $query->select('id', 'first_name', 'email', 'device_token')->limit($limit)->get();
                    break;
                case 'active':
                    $users = $query->where('is_account_restricted', false)
                        ->select('id', 'first_name', 'email', 'device_token')
                        ->limit($limit)
                        ->get();
                    break;
                case 'inactive':
                    $users = $query->where('is_account_restricted', true)
                        ->select('id', 'first_name', 'email', 'device_token')
                        ->limit($limit)
                        ->get();
                    break;
                default:
                    $users = collect();
            }

            return response()->json([
                'success' => true,
                'users' => $users,
                'total_count' => $users->count()
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to get users: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to load users'
            ], 500);
        }
    }

    /**
     * Get recipients based on type
     */
    private function getRecipients(string $type, array $specificUsers = [])
    {
        switch ($type) {
            case 'all':
                return User::get();
            case 'specific':
                return User::whereIn('id', $specificUsers)->get();
            default:
                return collect();
        }
    }

    /**
     * Send push notification to a user
     * Replace this with your actual push notification service
     */

    private function sendPushNotification($user, $data)
    {
        try {
            if (!$user->device_token) {
                return;
            }
            $options = [
                'category' => 'general',
                'priority' => $data['priority'] ?? 'high',
            ];
            SendPushNotificationJob::dispatch(
                $user,
                (string) $data['title'],
                (string) $data['message'],
                $options
            );
        } catch (\Exception $e) {
            Log::warning("Push notification failed for user {$user->id}: " . $e->getMessage());
        }
    }



    /**
     * Store notification record in database (optional)
     */
    private function storeNotificationRecord($userId, $data)
    {
        // Optional: Store notification history in database
        /*
        DB::table('push_notifications')->insert([
            'user_id' => $userId,
            'title' => $data['title'],
            'message' => $data['message'],
            'priority' => $data['priority'],
            'sent_at' => $data['sent_at'],
            'created_at' => now(),
            'updated_at' => now()
        ]);
        */
    }


    /**
     * Get users for dropdown (AJAX endpoint)
     */
    public function getUsersForDropdown(Request $request)
    {
        try {
            $type = $request->get('type', 'all');
            $limit = $request->get('limit', 100); // Limit for performance

            $query = User::query();

            switch ($type) {
                case 'all':
                    $users = $query
                        ->select('id', 'first_name', 'email', 'device_token')
                        ->limit($limit)
                        ->get();
                    $totalCount = User::count();
                    break;

                case 'specific':
                    // For specific selection, return a manageable list
                    $users = $query
                        ->select('id', 'first_name', 'email')
                        ->orderBy('first_name')
                        ->limit($limit)
                        ->get();
                    $totalCount = $users->count();
                    break;

                default:
                    $users = collect();
                    $totalCount = 0;
            }

            return response()->json([
                'success' => true,
                'users' => $users,
                'total_count' => $totalCount
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to load users',
                'data'  => Utility::getExceptionDetails($e)
            ], 500);
        }
    }
}
