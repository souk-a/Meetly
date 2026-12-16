<?php

namespace App\Http\Controllers;

use App\Models\Chat;
use App\Models\Message;
use App\Models\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ChatController extends Controller
{
    /**
     * Affiche les conversations actives, les demandes reçues et celles envoyées.
     */
    public function index()
    {
        $userId = Auth::id();
        $me     = Auth::user()->load('interets');

        // Marque comme lues les notifications de message et de match de l'utilisateur.
        Notification::where('user_id', $userId)
            ->where('lu', false)
            ->whereIn('type', ['message', 'match'])
            ->update(['lu' => true]);

        // Charge les conversations acceptées auxquelles l'utilisateur participe.
        $chats = Chat::where('request_statut', 'accepte')
            ->whereHas('match', function ($q) use ($userId) {
                $q->where(function ($q2) use ($userId) {
                    $q2->where('user_1_id', $userId)
                       ->orWhere('user_2_id', $userId);
                });
            })
            ->with(['match.user1.interets', 'match.user2.interets'])
            ->get();

        // Charge les demandes reçues et le premier message pour afficher le score de compatibilité.
        $pendingRequests = Chat::where('request_statut', 'en_attente')
            ->whereHas('match', function ($q) use ($userId) {
                $q->where('user_2_id', $userId);
            })
            ->with(['match.user1.interets', 'messages' => function ($q) {
                $q->oldest('date_envoi');
            }])
            ->get()
            ->map(function ($chat) use ($me) {
                $chat->matchScore = $me->matchScore($chat->match->user1);
                return $chat;
            });

        // Charge les demandes envoyées par l'utilisateur et calcule leur score de compatibilité.
        $sentRequests = Chat::where('request_statut', 'en_attente')
            ->whereHas('match', function ($q) use ($userId) {
                $q->where('user_1_id', $userId);
            })
            ->with(['match.user2.interets', 'messages' => function ($q) {
                $q->oldest('date_envoi');
            }])
            ->get()
            ->map(function ($chat) use ($me) {
                $chat->matchScore = $me->matchScore($chat->match->user2);
                return $chat;
            });

        return view('chats', compact('chats', 'pendingRequests', 'sentRequests'));
    }

    /**
     * Affiche une conversation après avoir vérifié l'accès et marqué les messages reçus comme lus.
     */
    public function show(Chat $chat)
    {
        $userId = Auth::id();
        $match  = $chat->match;

        // Seuls les deux participants du match peuvent consulter la conversation.
        if ($match->user_1_id !== $userId && $match->user_2_id !== $userId) {
            abort(403);
        }

        // Une demande refusée n'est pas accessible comme conversation.
        if ($chat->request_statut === 'refuse') {
            abort(404);
        }

        // Marque comme lus les messages non lus envoyés par l'autre participant.
        Message::where('chat_id', $chat->id)
            ->where('user_id', '!=', $userId)
            ->where('lu', false)
            ->update(['lu' => true]);

        $messages  = $chat->messages()->with('user')->orderBy('date_envoi')->get();
        $otherUser = $match->user_1_id === $userId ? $match->user2 : $match->user1;
        // Indique si l'utilisateur actuel est le destinataire de la demande initiale.
        $isRecipient = $match->user_2_id === $userId;

        // Charge les centres d'intérêt des deux personnes pour calculer leur compatibilité.
        Auth::user()->load('interets');
        $otherUser->load('interets');
        $matchScore = Auth::user()->matchScore($otherUser);

        return view('chat_detail', compact('chat', 'messages', 'otherUser', 'isRecipient', 'matchScore'));
    }

    /**
     * Enregistre un message dans une conversation active et avertit son destinataire.
     */
    public function sendMessage(Request $request, Chat $chat)
    {
        // Vérifie que le contenu du message est présent et ne dépasse pas la limite.
        $request->validate(['contenu' => 'required|string|max:2000']);

        $userId = Auth::id();
        $match  = $chat->match;

        // Vérifie que l'expéditeur fait partie du match associé à la conversation.
        if ($match->user_1_id !== $userId && $match->user_2_id !== $userId) {
            abort(403);
        }

        // Les messages ne peuvent être envoyés qu'après acceptation de la demande.
        if ($chat->request_statut !== 'accepte') {
            return back()->with('error', 'La conversation n\'est pas encore active.');
        }

        // Enregistre le message comme non lu pour son destinataire.
        Message::create([
            'chat_id'    => $chat->id,
            'user_id'    => $userId,
            'contenu'    => $request->contenu,
            'date_envoi' => now(),
            'lu'         => false,
        ]);

        $otherId = $match->user_1_id === $userId ? $match->user_2_id : $match->user_1_id;

        // Met à jour la notification non lue de cet expéditeur, ou en crée une nouvelle.
        $existing = Notification::where('user_id', $otherId)
            ->where('from_user_id', $userId)
            ->where('type', 'message')
            ->where('lu', false)
            ->first();

        if ($existing) {
            $existing->update([
                'contenu' => Auth::user()->prenom . ' t\'a envoyé un nouveau message.',
                'updated_at' => now(),
            ]);
        } else {
            Notification::create([
                'user_id'      => $otherId,
                'from_user_id' => $userId,
                'titre'        => 'Nouveau message',
                'contenu'      => Auth::user()->prenom . ' t\'a envoyé un message.',
                'type'         => 'message',
            ]);
        }

        return redirect()->route('chats.show', $chat);
    }

    /**
     * Accepte ou refuse une demande de message reçue.
     */
    public function respondToRequest(Request $request, Chat $chat)
    {
        // Limite la réponse aux deux actions reconnues.
        $request->validate(['action' => 'required|in:accept,decline']);

        $userId = Auth::id();
        $match  = $chat->match;

        // Seul le destinataire de la demande peut y répondre.
        if ($match->user_2_id !== $userId) {
            abort(403);
        }

        if ($request->action === 'accept') {
            // Active la conversation et informe l'expéditeur que sa demande a été acceptée.
            $chat->update(['request_statut' => 'accepte']);

            Notification::create([
                'user_id'      => $match->user_1_id,
                'from_user_id' => $userId,
                'titre'        => 'Demande acceptée!',
                'contenu'      => Auth::user()->prenom . ' a accepté ta demande de message.',
                'type'         => 'match',
            ]);

            return redirect()->route('chats.show', $chat);
        }

        // Refuse la demande et informe son expéditeur.
        $chat->update(['request_statut' => 'refuse']);

        Notification::create([
            'user_id'      => $match->user_1_id,
            'from_user_id' => $userId,
            'titre'        => 'Demande refusée',
            'contenu'      => 'Ta demande de message n\'a pas été acceptée.',
            'type'         => 'systeme',
        ]);

        return redirect()->route('chats');
    }
}
