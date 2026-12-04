<?php

namespace App\Http\Controllers;

use App\Models\GameSession;
use App\Models\Item;
use Illuminate\Http\Request;

class GameSessionController extends Controller
{
    public function create(GameSession $game_session): GameSession
    {
        try {
            $game_session = GameSession::create([
                'credits' => GameSession::INITIAL_CREDITS,
                'expires_at' => now()->addHour(),
            ]);

            if ($game_session) {
                $starter = Item::find(1);
                $game_session->inventory()->attach($starter);
                $game_session->update(['equipped_item_id' => $starter?->id]);
            }

        } catch (\Exception $e) {
            echo 'Caught exception: ', $e->getMessage(), "\n";
        }

        return $game_session;
    }

    public function show(GameSession $game_session): GameSession
    {
        return $game_session->load('inventory.shop');
    }

    public function update(Request $request, GameSession $game_session): GameSession
    {
        $validated = $request->validate([
            'credits' => ['required', 'integer', 'min:0', 'max:'.$game_session->credits],
        ]);

        $game_session->deductCredits($validated['credits']);

        return $game_session->refresh();
    }
}
