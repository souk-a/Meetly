<?php

namespace App\Http\Controllers;

use App\Mail\MessageRequestMail;
use App\Models\Chat;
use App\Models\Match_;
use App\Models\Message;
use App\Models\Notification;
use App\Models\UserBlock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;

class SwipeController extends Controller
{
    /**
     * Enregistre un refus ou un like, puis crée une demande de message ou un match réciproque.
     */
    public function swipe(Request $request)
    {
        // Vérifie l'identifiant du profil visé, l'action et le message facultatif.
        $request->validate([
            'user_id' => 'required|exists:users,id',
            'action'  => 'required|in:like,pass',
            'message' => 'nullable|string|max:500',
        ]);

        $userId   = Auth::id();
        $targetId = $request->user_id;

        // Empêche un utilisateur d'effectuer une action sur son propre profil.
        if ($userId === (int) $targetId) {
            return response()->json(['error' => 'Action invalide.'], 422);
        }

        // Vérifie qu'aucun des deux utilisateurs n'a bloqué l'autre.
        $isBlocked = UserBlock::query()
            ->where(function ($query) use ($userId, $targetId) {
                $query->where('blocker_id', $userId)->where('blocked_id', $targetId);
            })
            ->orWhere(function ($query) use ($userId, $targetId) {
                $query->where('blocker_id', $targetId)->where('blocked_id', $userId);
            })
            ->exists();

        if ($isBlocked) {
            return response()->json(['error' => 'Ce profil n est plus disponible.'], 422);
        }

        // Enregistre un refus après avoir supprimé un éventuel refus précédent dans le même sens.
        if ($request->action === 'pass') {
            Match_::query()
                ->where('user_1_id', $userId)
                ->where('user_2_id', $targetId)
                ->where('statut', 'refuse')
                ->delete();

            Match_::create([
                'user_1_id' => $userId,
                'user_2_id' => $targetId,
                'statut'    => 'refuse',
            ]);

            return response()->json(['status' => 'passed']);
        }

        // Un like doit inclure un message non vide.
        $message = trim($request->message ?? '');
        if ($message === '') {
            return response()->json(['error' => 'Un message est requis pour liker.'], 422);
        }

        $sender = Auth::user();

        // Recherche un like en attente de la personne visée vers l'utilisateur actuel.
        $existingMatch = Match_::where('user_1_id', $targetId)
            ->where('user_2_id', $userId)
            ->where('statut', 'en_attente')
            ->first();

        if ($existingMatch) {
            // Accepte le like réciproque et crée une conversation avec le message initial.
            $existingMatch->update(['statut' => 'accepte']);
            $chat = Chat::create([
                'match_id'       => $existingMatch->id,
                'request_statut' => 'accepte',
            ]);

            Message::create([
                'chat_id'    => $chat->id,
                'user_id'    => $userId,
                'contenu'    => $message,
                'date_envoi' => now(),
                'lu'         => false,
            ]);

            // Informe les deux personnes que le match est créé.
            Notification::create([
                'user_id'      => $targetId,
                'from_user_id' => $userId,
                'titre'        => 'C\'est un match!',
                'contenu'      => $sender->prenom . ' et toi avez matché! Vérifie tes messages.',
                'type'         => 'match',
            ]);
            Notification::create([
                'user_id'      => $userId,
                'from_user_id' => $targetId,
                'titre'        => 'C\'est un match!',
                'contenu'      => 'Vous avez matché! Ton message a été envoyé.',
                'type'         => 'match',
            ]);

            return response()->json(['status' => 'matched', 'message' => 'C\'est un match!']);
        }

        // Sans like réciproque, crée une demande de message en attente.
        $match = Match_::create([
            'user_1_id' => $userId,
            'user_2_id' => $targetId,
            'statut'    => 'en_attente',
        ]);

        $chat = Chat::create([
            'match_id'       => $match->id,
            'request_statut' => 'en_attente',
        ]);

        Message::create([
            'chat_id'    => $chat->id,
            'user_id'    => $userId,
            'contenu'    => $message,
            'date_envoi' => now(),
            'lu'         => false,
        ]);

        // Notifie le destinataire de la demande de message.
        Notification::create([
            'user_id'      => $targetId,
            'from_user_id' => $userId,
            'titre'        => 'Nouvelle demande de message',
            'contenu'      => $sender->prenom . ' t\'a envoyé une demande de message.',
            'type'         => 'message',
        ]);

        // Tente d'envoyer un courriel si le destinataire a une adresse enregistrée.
        $target = \App\Models\User::find($targetId);
        if ($target && !empty($target->email)) {
            try {
                Mail::to($target->email)->send(new MessageRequestMail($sender, $message));
            } catch (\Exception $e) {
                // L'échec du courriel n'empêche pas la demande de message d'être créée.
            }
        }

        return response()->json(['status' => 'liked']);
    }
}
