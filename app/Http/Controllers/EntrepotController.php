<?php

namespace App\Http\Controllers;

use App\Models\Entrepot;
use App\Models\Produit;
use App\Models\Stock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class EntrepotController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->input('search');
        $resultats = null;

        // Récupération de tous les entrepôts pour la grille d'accueil
        $entrepots = Entrepot::all();

        // Coordonnées GPS des villes des entrepôts pour interroger l'API météo
        $coordsParVille = [
            'Lille'     => ['lat' => 50.6292, 'lon' => 3.0573],
            'Paris'     => ['lat' => 48.8566, 'lon' => 2.3522],
            'Nantes'    => ['lat' => 47.2184, 'lon' => -1.5536],
            'Lyon'      => ['lat' => 45.7640, 'lon' => 4.8357],
            'Marseille' => ['lat' => 43.2965, 'lon' => 5.3698],
            'Bordeaux'  => ['lat' => 44.8378, 'lon' => -0.5792],
        ];

        // Récupération de la température actuelle pour chaque entrepôt
        foreach ($entrepots as $entrepot) {
            $ville = $this->detecterVille($entrepot->nom ?? '');
            $entrepot->temperature = null;

            if ($ville && isset($coordsParVille[$ville])) {
                $lat = $coordsParVille[$ville]['lat'];
                $lon = $coordsParVille[$ville]['lon'];

                $entrepot->temperature = Cache::remember("meteo_entrepot_{$ville}", now()->addMinutes(15), function () use ($lat, $lon) {
                    try {
                        $response = Http::timeout(5)->get('https://api.open-meteo.com/v1/forecast', [
                            'latitude' => $lat,
                            'longitude' => $lon,
                            'current' => 'temperature_2m',
                        ]);

                        if ($response->successful()) {
                            return $response->json('current.temperature_2m');
                        }
                    } catch (\Throwable $e) {
                        return null;
                    }

                    return null;
                });
            }
        }

        // Si une recherche globale est effectuée
        if ($search) {
            $resultats = Stock::with(['produit', 'entrepot', 'entrepriseCliente'])
                ->whereHas('produit', function ($query) use ($search) {
                    $query->where('nom', 'like', "%{$search}%")
                        ->orWhere('reference', 'like', "%{$search}%");
                })
                ->get();
        }

        return view('entrepots.index', compact('entrepots', 'resultats', 'search'));
    }

    /**
     * Détecte la ville associée à partir du nom de l'entrepôt
     */
    private function detecterVille(string $nom): ?string
    {
        foreach (['Lille', 'Paris', 'Nantes', 'Lyon', 'Marseille', 'Bordeaux'] as $ville) {
            if (str_contains($nom, $ville)) {
                return $ville;
            }
        }

        if (str_contains($nom, 'Île-de-France') || str_contains($nom, 'Ile-de-France')) {
            return 'Paris';
        }

        return null;
    }

    public function show($id)
    {
        $entrepot = Entrepot::with('stocks.produit')->findOrFail($id);
        $produitsCatalogue = Produit::orderBy('nom')->get();

        return view('entrepots.show', compact('entrepot', 'produitsCatalogue'));
    }

    /**
     * Ajouter un article / stock dans un entrepôt :
     * - mode 'new' : crée un nouveau produit + la ligne de stock
     * - mode 'existing' : reprend un produit existant de la table produits + crée/incrémente la ligne de stock
     */
    public function storeStock(Request $request, $id)
    {
        $entrepot = Entrepot::findOrFail($id);
        $mode = $request->input('mode', 'new');

        if ($mode === 'existing') {
            $validated = $request->validate([
                'produit_id' => ['required', 'integer', 'exists:produits,id'],
                'quantite' => ['required', 'integer', 'min:0'],
            ], [
                'produit_id.required' => 'Veuillez sélectionner un article existant.',
                'produit_id.exists' => 'L’article sélectionné n’existe pas dans le catalogue.',
                'quantite.required' => 'La quantité est obligatoire.',
                'quantite.integer' => 'La quantité doit être un nombre entier (pas de décimales).',
                'quantite.min' => 'La quantité ne peut pas être négative.',
            ]);

            return DB::transaction(function () use ($entrepot, $validated) {
                $now = now();
                $produit = Produit::findOrFail($validated['produit_id']);

                $stock = Stock::where('entrepot_id', $entrepot->id)
                    ->where('produit_id', $produit->id)
                    ->first();

                if ($stock) {
                    $updateData = [
                        'quantite' => (int) $stock->quantite + (int) $validated['quantite'],
                    ];
                    if (Schema::hasColumn('stocks', 'dateMaj')) {
                        $updateData['dateMaj'] = $now;
                    }
                    $stock->update($updateData);
                } else {
                    $stockData = [
                        'entrepot_id' => $entrepot->id,
                        'produit_id' => $produit->id,
                        'quantite' => (int) $validated['quantite'],
                    ];

                    if (Schema::hasColumn('stocks', 'entreprise_cliente_id')) {
                        $stockData['entreprise_cliente_id'] = $entrepot->entreprise_cliente_id ?? 1;
                    }
                    if (Schema::hasColumn('stocks', 'dateMaj')) {
                        $stockData['dateMaj'] = $now;
                    }
                    if (Schema::hasColumn('stocks', 'dateCreation')) {
                        $stockData['dateCreation'] = $now;
                    }

                    $stock = Stock::create($stockData);
                }

                return response()->json([
                    'success' => true,
                    'message' => 'Stock mis à jour avec l’article existant.',
                    'stock' => $stock->load('produit'),
                ], 201);
            });
        }

        $validated = $request->validate([
            'reference' => ['required', 'string', 'regex:/^ART-\d{4}$/', Rule::unique('produits', 'reference')],
            'nom' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:500'],
            'categorie' => ['required', 'string', 'max:100'],
            'quantite' => ['required', 'integer', 'min:0'],
        ], [
            'reference.required' => 'La référence est obligatoire.',
            'reference.regex' => 'La référence doit respecter exactement le format ART-xxxx (4 chiffres, ex. : ART-1234).',
            'reference.unique' => 'Cette référence existe déjà dans la table produits : utilisez l’option "Article existant".',
            'nom.required' => 'Le nom du produit est obligatoire.',
            'description.max' => 'La description ne peut pas dépasser 500 caractères.',
            'categorie.required' => 'La catégorie est obligatoire.',
            'quantite.required' => 'La quantité est obligatoire.',
            'quantite.integer' => 'La quantité doit être un nombre entier (pas de décimales).',
            'quantite.min' => 'La quantité ne peut pas être négative.',
        ]);

        return DB::transaction(function () use ($entrepot, $validated) {
            $now = now();

            $produitData = [
                'reference' => $validated['reference'],
                'nom' => $validated['nom'],
            ];

            if (Schema::hasColumn('produits', 'description')) {
                $produitData['description'] = $validated['description'] !== '' ? $validated['description'] : null;
            } elseif (Schema::hasColumn('produits', 'libelle')) {
                $produitData['libelle'] = $validated['description'] !== '' ? $validated['description'] : null;
            }

            if (Schema::hasColumn('produits', 'categorie')) {
                $produitData['categorie'] = $validated['categorie'];
            } elseif (Schema::hasColumn('produits', 'categorie_libelle')) {
                $produitData['categorie_libelle'] = $validated['categorie'];
            }

            if (Schema::hasColumn('produits', 'dateMaj')) {
                $produitData['dateMaj'] = $now;
            }
            if (Schema::hasColumn('produits', 'dateCreation')) {
                $produitData['dateCreation'] = $now;
            }

            $produit = Produit::create($produitData);

            $stockData = [
                'entrepot_id' => $entrepot->id,
                'produit_id' => $produit->id,
                'quantite' => (int) $validated['quantite'],
            ];

            if (Schema::hasColumn('stocks', 'entreprise_cliente_id')) {
                $stockData['entreprise_cliente_id'] = $entrepot->entreprise_cliente_id ?? 1;
            }
            if (Schema::hasColumn('stocks', 'dateMaj')) {
                $stockData['dateMaj'] = $now;
            }
            if (Schema::hasColumn('stocks', 'dateCreation')) {
                $stockData['dateCreation'] = $now;
            }

            $stock = Stock::create($stockData);

            return response()->json([
                'success' => true,
                'message' => 'Nouvel article créé et ajouté au stock.',
                'stock' => $stock->load('produit'),
            ], 201);
        });
    }

    /**
     * Modifier un article / stock existant
     */
    public function updateStock(Request $request, $stockId)
    {
        $stock = Stock::with('produit')->findOrFail($stockId);

        $uniqueRefRule = Rule::unique('produits', 'reference');
        if ($stock->produit_id) {
            $uniqueRefRule = $uniqueRefRule->ignore($stock->produit_id);
        }

        $validated = $request->validate([
            'reference' => ['required', 'string', 'regex:/^ART-\d{4}$/', $uniqueRefRule],
            'nom' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:500'],
            'categorie' => ['required', 'string', 'max:100'],
            'quantite' => ['required', 'integer', 'min:0'],
        ], [
            'reference.required' => 'La référence est obligatoire.',
            'reference.regex' => 'La référence doit respecter exactement le format ART-xxxx (4 chiffres, ex. : ART-1234).',
            'reference.unique' => 'Cette référence existe déjà sur un autre article.',
            'nom.required' => 'Le nom du produit est obligatoire.',
            'description.max' => 'La description ne peut pas dépasser 500 caractères.',
            'categorie.required' => 'La catégorie est obligatoire.',
            'quantite.required' => 'La quantité est obligatoire.',
            'quantite.integer' => 'La quantité doit être un nombre entier (pas de décimales).',
            'quantite.min' => 'La quantité ne peut pas être négative.',
        ]);

        return DB::transaction(function () use ($stock, $validated) {
            $now = now();

            if ($stock->produit) {
                $produitData = [
                    'reference' => $validated['reference'],
                    'nom' => $validated['nom'],
                ];

                if (Schema::hasColumn('produits', 'description')) {
                    $produitData['description'] = $validated['description'] !== '' ? $validated['description'] : null;
                } elseif (Schema::hasColumn('produits', 'libelle')) {
                    $produitData['libelle'] = $validated['description'] !== '' ? $validated['description'] : null;
                }

                if (Schema::hasColumn('produits', 'categorie')) {
                    $produitData['categorie'] = $validated['categorie'];
                } elseif (Schema::hasColumn('produits', 'categorie_libelle')) {
                    $produitData['categorie_libelle'] = $validated['categorie'];
                }

                if (Schema::hasColumn('produits', 'dateMaj')) {
                    $produitData['dateMaj'] = $now;
                }

                $stock->produit->update($produitData);
            }

            $stockData = [
                'quantite' => (int) $validated['quantite'],
            ];

            if (Schema::hasColumn('stocks', 'dateMaj')) {
                $stockData['dateMaj'] = $now;
            }

            $stock->update($stockData);

            return response()->json([
                'success' => true,
                'message' => 'Article mis à jour.',
                'stock' => $stock->fresh('produit'),
            ], 200);
        });
    }

    /**
     * Supprimer un article / stock
     */
    public function destroyStock($stockId)
    {
        $stock = Stock::findOrFail($stockId);
        $stock->delete();

        return response()->json([
            'success' => true,
            'message' => 'Article supprimé du stock.',
        ], 200);
    }

    // ==========================================
    // MÉTHODES POUR L'API (Interne & Externe)
    // ==========================================

    /**
     * API : Récupérer la liste de tous les entrepôts avec leurs stocks
     */
    public function apiIndex()
    {
        $entrepots = Entrepot::with('stocks.produit')->get();

        return response()->json([
            'success' => true,
            'data' => $entrepots
        ], 200);
    }

    /**
     * API : Récupérer un entrepôt spécifique par son ID
     */
    public function apiShow($id)
    {
        $entrepot = Entrepot::with('stocks.produit')->find($id);

        if (!$entrepot) {
            return response()->json([
                'success' => false,
                'message' => 'Entrepôt non trouvé'
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $entrepot
        ], 200);
    }
}
