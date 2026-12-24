<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\LoyaltyPoint;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

class LoyaltyController extends Controller
{
    // GET /v1/loyalty-points
    public function index(Request $request)
    {
        $points = LoyaltyPoint::where('user_id', $request->user()->id)
            ->where(function ($query) {
                $query->whereNull('expires_at')
                      ->orWhere('expires_at', '>', now());
            })
            ->sum('points');

        return response()->json(['points' => $points]);
    }

    // GET /v1/loyalty-points/history
    public function history(Request $request)
    {
        $points = LoyaltyPoint::where('user_id', $request->user()->id)
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($points);
    }

    // POST /v1/loyalty-points/redeem
    public function redeem(Request $request)
    {
        $request->validate([
            'points' => 'required|integer|min:1',
        ]);

        $user = $request->user();
        $totalPoints = LoyaltyPoint::where('user_id', $user->id)
            ->where(function ($query) {
                $query->whereNull('expires_at')
                      ->orWhere('expires_at', '>', now());
            })
            ->sum('points');

        if ($totalPoints < $request->points) {
            return response()->json(['message' => 'Insufficient points'], 400);
        }

        // Create redemption record
        LoyaltyPoint::create([
            'user_id' => $user->id,
            'points' => -$request->points,
            'type' => 'redeem',
            'description' => 'Redeemed ' . $request->points . ' points',
        ]);

        return response()->json([
            'message' => 'Points redeemed successfully',
            'remaining_points' => $totalPoints - $request->points
        ]);
    }
}
