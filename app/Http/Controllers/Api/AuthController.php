<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use App\User;

class AuthController extends Controller
{
    /**
     * Authenticate user from Electron app.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function login(Request $request)
    {
        $request->validate([
            'username' => 'required',
            'password' => 'required',
        ]);

        $user = User::where('username', $request->username)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json([
                'message' => 'Credenciales inválidas.'
            ], 401);
        }

        // Destroy existing web session if any to enforce single active session
        $previous_session = $user->session_id;
        if ($previous_session) {
            \Illuminate\Support\Facades\Session::getHandler()->destroy($previous_session);
            $user->session_id = null;
        }

        // Generate a new API token every time a new login occurs from Electron to invalidate previous Electron instances
        $user->api_token = Str::random(80);
        $user->save();

        return response()->json([
            'user' => [
                'id' => $user->id,
                'nombre' => $user->nombre,
                'email' => $user->email,
                'rol' => $user->rol, // Roles handled by Shinobi
            ],
            'api_token' => $user->api_token,
        ]);
    }

    /**
     * Validate or link MAC address.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function validateMac(Request $request)
    {
        $request->validate([
            'mac_address' => 'required',
        ]);

        $user = $request->user();

        if ($user->is_blocked) {
            return response()->json([
                'success' => false,
                'message' => 'Tu cuenta ha sido bloqueada temporalmente por políticas de seguridad.',
                'is_blocked' => true
            ], 403);
        }

        // Check if user has "alumno" role
        if (!$user->hasRole('alumno')) {
             return response()->json([
                'success' => true,
                'message' => 'Acceso libre para administradores/soporte.'
            ]);
        }

        if (!$user->mac_address) {
            // Link MAC address for the first time
            $user->mac_address = $request->mac_address;
            $user->save();

            return response()->json([
                'success' => true,
                'message' => 'Dirección MAC vinculada con éxito.'
            ]);
        }

        $macs = array_map('trim', explode(',', $user->mac_address));
        if (!in_array($request->mac_address, $macs)) {
            return response()->json([
                'success' => false,
                'message' => 'Este dispositivo no está autorizado para esta cuenta. Por favor contacta a soporte.',
                'pending_request' => true,
                'is_blocked' => false
            ], 403);
        }

        return response()->json([
            'success' => true,
            'message' => 'Dispositivo validado.'
        ]);
    }

    /**
     * Request authorization for a new MAC address.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function requestMacAuth(Request $request)
    {
        $request->validate([
            'mac_address' => 'required',
        ]);

        $user = $request->user();
        if ($user->hasRole('alumno')) {
            $user->pending_mac_address = $request->mac_address;
            $user->save();
        }

        return response()->json([
            'success' => true,
            'message' => 'Solicitud de autorización enviada al administrador.'
        ]);
    }

    /**
     * Register a security strike for the authenticated user from Electron.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function registerStrike(Request $request)
    {
        $user = $request->user();
        if ($user) {
            $action = (string) ($request->input('action') ?: $request->input('reason') ?: 'Unknown');
            $rawDetails = (string) ($request->input('details') ?: $request->input('reason') ?: '');
            $points = 10; // Default

            $isFeedbackMode = filter_var($request->input('feedback_mode', false), FILTER_VALIDATE_BOOLEAN) || filter_var($request->input('feedbackMode', false), FILTER_VALIDATE_BOOLEAN) || ($rawDetails === 'Feedback Mode');

            // Map actions to severity points (Threshold = 100)
            if (in_array($action, ['Copy', 'Cut', 'Paste', 'PrintScreen', 'Save', 'View Source', 'Snipping Tool', 'Mac Screenshot'])) {
                $points = 34;
            }
            elseif (in_array($action, ['DevTools', 'F12'])) {
                $points = 50;
            }
            elseif ($action === 'Right Click') {
                $points = 20;
            }
            elseif (in_array($action, ['Shift', 'Restricted Key / Modifier'])) {
                $points = 5;
            }
            elseif (strpos($action, 'Volume') !== false) {
                $points = 0;
            }

            $graveBlock = ($isFeedbackMode && $points > 0);
            if ($graveBlock) {
                $points = 100;
            }

            $user->strikes += $points;

            $status = 'warning';
            if ($user->strikes >= 100) {
                $user->is_blocked = true;
                $status = 'blocked';
            }

            $user->save();

            $summary = trim($rawDetails);
            if ($summary === '' || strcasecmp($summary, 'Feedback Mode') === 0 || strcasecmp($summary, 'Electron App') === 0) {
                $summary = $action;
            }

            $encodedDetails = \App\Helpers\StrikeDetailsHelper::encode([
                'action' => $action,
                'summary' => $summary,
                'key' => $request->input('key'),
                'code' => $request->input('code'),
                'combo' => $request->input('combo'),
                'modifiers' => $request->input('modifiers', []),
                'event_type' => $request->input('event_type'),
                'screen' => $request->input('screen'),
                'screen_type' => $request->input('screen_type'),
                'course' => $request->input('course'),
                'resource' => $request->input('resource'),
                'location_detail' => $request->input('location_detail'),
                'url' => $request->input('url'),
                'points' => $points,
                'total_strikes' => (int) $user->strikes,
                'feedback_mode' => $isFeedbackMode,
                'grave_block' => $graveBlock,
                'source' => 'production',
                'client' => $request->input('client', 'Electron'),
                'os' => $request->input('os'),
            ]);

            \App\Models\UserStrikeHistory::create([
                'user_id' => $user->id,
                'action' => $action,
                'details' => $encodedDetails,
            ]);

            return response()->json([
                'status' => $status,
                'strikes' => $user->strikes,
                'max_strikes' => 100,
                'points_added' => $points
            ]);
        }
        return response()->json(['status' => 'error'], 400);
    }

    /**
     * Get recent strikes and severity metrics for the locked view.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getLockedDetails(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'No autorizado.'], 401);
        }

        $history = \App\Models\UserStrikeHistory::where('user_id', $user->id)
            ->latest()
            ->take(5)
            ->get();

        $recentHistory = \App\Models\UserStrikeHistory::where('user_id', $user->id)
            ->latest()
            ->take(10)
            ->get();

        $totalSeverity = 0;
        $itemsCount = 0;

        foreach ($recentHistory as $h) {
            $act = $h->action;
            $pts = 10; // BASE

            if (in_array($act, ['Copy', 'Cut', 'Paste', 'PrintScreen', 'Save', 'View Source', 'DevTools', 'F12'])) {
                $pts = 100;
            } elseif ($act === 'Right Click') {
                $pts = 50;
            } elseif (in_array($act, ['Shift', 'Restricted Key / Modifier'])) {
                $pts = 10;
            } elseif (strpos($act, 'Volume') !== false) {
                $pts = 0;
            }

            $totalSeverity += $pts;
            $itemsCount++;
        }

        $avgSeverity = $itemsCount > 0 ? $totalSeverity / $itemsCount : 0;

        $isGraveBlock = $recentHistory->contains(function ($h) {
            $decoded = \App\Helpers\StrikeDetailsHelper::decode($h->details, $h->action);
            return !empty($decoded['grave_block']);
        });

        if ($isGraveBlock) {
            $avgSeverity = 100;
        }

        return response()->json([
            'success' => true,
            'user' => [
                'id' => $user->id,
                'nombre_completo' => $user->nombre_completo,
                'is_blocked' => $user->is_blocked,
                'strikes' => $user->strikes,
            ],
            'avg_severity' => $avgSeverity,
            'is_grave_block' => $isGraveBlock,
            'history' => $history
        ]);
    }
}
