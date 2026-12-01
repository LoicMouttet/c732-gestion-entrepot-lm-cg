@extends('layouts.app')

@section('content')
    @php
        $categoriesEntrepot = $entrepot->stocks
            ->map(fn($stock) => $stock->produit->categorie ?? null)
            ->filter()
            ->unique()
            ->sort()
            ->values();

        $categoriesModal = $categoriesEntrepot->isNotEmpty()
            ? $categoriesEntrepot
            : collect(['Épicerie', 'Produits frais', 'Boissons', 'Entretien & Hygiène']);

        $catalogue = $produitsCatalogue ?? \App\Models\Produit::orderBy('nom')->get();

        $totalQuantiteStock = (float) $entrepot->stocks->sum('quantite');
        $capaciteTotale = (float) ($entrepot->capaciteTotale ?? 0);
        $tauxOccupation = $capaciteTotale > 0
            ? (int) round(min(100, max(0, ($totalQuantiteStock / $capaciteTotale) * 100)))
            : 0;
    @endphp

        <!-- En-tête de la page de l'entrepôt -->
    <div class="mb-6 flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $entrepot->nom }}</h1>
            <p class="text-sm text-gray-500"><i class="fa-solid fa-location-dot mr-1"></i> {{ $entrepot->adresse }}</p>
        </div>
        <div class="flex items-center gap-3">
            <a href="{{ route('home') }}" class="text-sm text-blue-900 hover:underline bg-white border border-gray-300 px-4 py-2 rounded-lg shadow-sm transition">
                <i class="fa-solid fa-arrow-left mr-1"></i> Retour aux entrepôts
            </a>
            <button onclick="openAddModal()" class="bg-blue-900 hover:bg-blue-800 text-white text-sm font-medium px-4 py-2 rounded-lg shadow-sm transition flex items-center gap-2">
                <i class="fa-solid fa-plus"></i> Ajouter un article
            </button>
        </div>
    </div>

    <!-- Taux d'occupation -->
    <div class="bg-white p-5 rounded-lg border border-gray-200 shadow-sm mb-6">
        <div class="flex justify-between items-center mb-2">
            <span class="text-sm font-medium text-gray-700">
                Taux d'occupation
                @if($capaciteTotale > 0)
                    <span class="text-xs text-gray-400 font-normal ml-1">({{ (int) $totalQuantiteStock }} / {{ (int) $capaciteTotale }} pcs)</span>
                @endif
            </span>
            <span class="text-sm font-bold text-gray-900">{{ $tauxOccupation }}%</span>
        </div>
        <div class="w-full bg-gray-200 rounded-full h-2.5 overflow-hidden">
            <div class="bg-blue-900 h-2.5 rounded-full transition-all duration-300" style="width: {{ $tauxOccupation }}%"></div>
        </div>
    </div>

    <!-- Barre d'outils (Recherche locale et Filtre par catégorie) -->
    <div class="bg-white p-4 rounded-lg border border-gray-200 shadow-sm mb-6 flex flex-col md:flex-row justify-between items-center gap-4">
        <div class="relative w-full md:w-96">
            <input type="text" id="searchInput" onkeyup="filterTable()" placeholder="Rechercher un article (nom ou référence)..." class="w-full bg-gray-50 border border-gray-300 rounded-lg pl-10 pr-4 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-900">
            <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-3 text-gray-400 text-sm"></i>
        </div>
        <div class="flex items-center gap-3 w-full md:w-auto justify-end">
            <select id="categoryFilter" onchange="filterTable()" class="bg-gray-50 border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-900">
                <option value="">Toutes les catégories</option>
                @foreach($categoriesEntrepot as $categorie)
                    <option value="{{ $categorie }}">{{ $categorie }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <!-- Tableau des stocks -->
    <div class="bg-white rounded-lg border border-gray-200 shadow-sm overflow-hidden">
        <table class="w-full text-left border-collapse" id="stockTable">
            <thead>
            <tr class="bg-gray-50 border-b border-gray-200 text-xs font-bold text-gray-500 uppercase tracking-wider">
                <th class="py-3.5 px-6">Référence</th>
                <th class="py-3.5 px-6">Nom du Produit</th>
                <th class="py-3.5 px-6">Catégorie</th>
                <th class="py-3.5 px-6">Quantité</th>
                <th class="py-3.5 px-6 text-right">Actions</th>
            </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 text-sm text-gray-700">
            @forelse($entrepot->stocks as $stock)
                @php
                    $refVal = $stock->produit->reference ?? 'N/A';
                    $nomVal = $stock->produit->nom ?? 'Produit sans nom';
                    $descVal = $stock->produit->description ?? ($stock->produit->libelle ?? '');
                    $catVal = $stock->produit->categorie ?? 'Standard';
                @endphp
                <tr id="article-{{ $stock->id }}" class="hover:bg-gray-50 transition">
                    <td class="py-4 px-6 font-medium text-blue-900">{{ $refVal }}</td>
                    <td class="py-4 px-6 font-medium text-gray-900">{{ $nomVal }}</td>
                    <td class="py-4 px-6">
                        <span class="bg-gray-100 text-gray-700 text-xs font-medium px-2.5 py-1 rounded">
                            {{ $catVal }}
                        </span>
                    </td>
                    <td class="py-4 px-6 font-semibold">{{ $stock->quantite }} pcs</td>
                    <td class="py-4 px-6 text-right space-x-3">
                        <button
                            type="button"
                            data-stock-id="{{ $stock->id }}"
                            data-ref="{{ $refVal }}"
                            data-nom="{{ $nomVal }}"
                            data-description="{{ $descVal }}"
                            data-categorie="{{ $catVal }}"
                            data-quantite="{{ $stock->quantite }}"
                            onclick="handleEditClick(this)"
                            class="text-blue-600 hover:text-blue-900 transition"
                            title="Modifier"
                        >
                            <i class="fa-solid fa-pen"></i>
                        </button>
                        <button
                            type="button"
                            data-stock-id="{{ $stock->id }}"
                            data-nom="{{ $nomVal }}"
                            onclick="handleDeleteClick(this)"
                            class="text-red-600 hover:text-red-900 transition"
                            title="Supprimer"
                        >
                            <i class="fa-solid fa-trash"></i>
                        </button>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="py-6 text-center text-gray-500 text-sm">
                        Aucun article en stock pour le moment dans cet entrepôt.
                    </td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <!-- MODALE D'AJOUT / ÉDITION -->
    <div id="stockModal" class="fixed inset-0 bg-black/50 hidden flex items-center justify-center z-50 p-4">
        <div class="bg-white rounded-xl shadow-2xl w-full max-w-md overflow-hidden">
            <div class="bg-blue-900 text-white px-6 py-4 flex justify-between items-center">
                <h3 id="modalTitle" class="font-bold text-lg">Ajouter un article</h3>
                <button type="button" onclick="closeModal()" class="text-white hover:text-gray-200 text-xl font-bold">&times;</button>
            </div>
            <div class="p-6 space-y-4">
                <input type="hidden" id="editingStockId" value="">

                <!-- Sélecteur de mode uniquement en création -->
                <div id="addModeSwitch" class="grid grid-cols-2 gap-2 bg-gray-100 p-1 rounded-lg">
                    <button type="button" id="modeNewBtn" onclick="setAddMode('new')" class="py-1.5 px-3 rounded-md text-xs font-bold bg-blue-900 text-white transition">
                        Nouvel article
                    </button>
                    <button type="button" id="modeExistingBtn" onclick="setAddMode('existing')" class="py-1.5 px-3 rounded-md text-xs font-bold text-gray-700 hover:bg-gray-200 transition">
                        Article existant
                    </button>
                </div>

                <!-- Bloc Article existant (catalogue produits) -->
                <div id="existingProductSection" class="hidden space-y-2">
                    <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Choisir un article existant</label>
                    <select id="existingProductSelect" class="w-full bg-gray-50 border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-900">
                        <option value="">-- Sélectionner un produit --</option>
                        @foreach($catalogue as $prod)
                            <option value="{{ $prod->id }}">
                                {{ $prod->reference }} — {{ $prod->nom }} ({{ $prod->categorie ?? 'Standard' }})
                            </option>
                        @endforeach
                    </select>
                    <p class="text-[11px] text-gray-400">Reprend l’article depuis la table produits et l’ajoute au stock de cet entrepôt.</p>
                </div>

                <!-- Bloc Nouvel article (ou Modification) -->
                <div id="newProductFields" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Référence</label>
                        <input type="text" id="modalRef" placeholder="Ex: ART-1234" class="w-full bg-gray-50 border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-900">
                        <p class="text-[11px] text-gray-400 mt-1">Format obligatoire : ART-xxxx (4 chiffres, unique)</p>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Nom du Produit</label>
                        <input type="text" id="modalName" placeholder="Ex: Conteneur acier" class="w-full bg-gray-50 border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-900">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Description</label>
                        <textarea id="modalDescription" rows="2" placeholder="Ex: Lot de pommes rouges fraîches en cagette" class="w-full bg-gray-50 border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-900"></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Catégorie</label>
                        <select id="modalCategory" class="w-full bg-gray-50 border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-900">
                            @foreach($categoriesModal as $categorie)
                                <option value="{{ $categorie }}">{{ $categorie }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <!-- Quantité (toujours visible) -->
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Quantité</label>
                    <input type="number" id="modalQty" min="0" step="1" placeholder="Ex: 50" class="w-full bg-gray-50 border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-900">
                    <p class="text-[11px] text-gray-400 mt-1">Entier positif uniquement (0 minimum)</p>
                </div>
            </div>
            <div class="bg-gray-50 px-6 py-3 flex justify-end gap-3 border-t border-gray-200">
                <button type="button" onclick="closeModal()" class="px-4 py-2 bg-gray-200 hover:bg-gray-300 text-gray-700 text-sm font-medium rounded-lg transition">Annuler</button>
                <button type="button" id="saveStockBtn" onclick="saveStockItem()" class="px-4 py-2 bg-blue-900 hover:bg-blue-800 text-white text-sm font-medium rounded-lg transition">Enregistrer</button>
            </div>
        </div>
    </div>

    <!-- MODALE DE SUPPRESSION -->
    <div id="deleteModal" class="fixed inset-0 bg-black/50 hidden flex items-center justify-center z-50 p-4">
        <div class="bg-white rounded-xl shadow-2xl w-full max-w-sm overflow-hidden text-center p-6">
            <div class="text-red-600 text-4xl mb-3"><i class="fa-solid fa-triangle-exclamation"></i></div>
            <h3 class="font-bold text-lg text-gray-800 mb-2">Confirmer la suppression</h3>
            <p class="text-xs text-gray-500 mb-6">Êtes-vous sûr de vouloir supprimer <span id="deleteItemName" class="font-bold text-gray-700"></span> ? Cette action est irréversible.</p>
            <div class="flex justify-center gap-3">
                <button type="button" onclick="closeDeleteModal()" class="px-4 py-2 bg-gray-200 hover:bg-gray-300 text-gray-700 text-sm font-medium rounded-lg transition">Annuler</button>
                <button type="button" id="confirmDeleteBtn" onclick="confirmDelete()" class="px-4 py-2 bg-red-600 hover:bg-red-700 text-white text-sm font-medium rounded-lg transition">Supprimer</button>
            </div>
        </div>
    </div>

    <!-- Scripts pour la gestion du tableau, des modales, du CRUD et du ciblage d'article -->
    <script>
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
        const entrepotId = {{ $entrepot->id }};
        const refRegex = /^ART-\d{4}$/;
        let addMode = 'new';
        let deletingStockId = null;

        function getExistingReferences(excludeStockId = null) {
            const refs = [];
            document.querySelectorAll('#stockTable tbody tr[id^="article-"]').forEach(row => {
                const rowId = row.id.replace('article-', '');
                if (excludeStockId && String(rowId) === String(excludeStockId)) return;
                const refText = row.children[0] ? row.children[0].innerText.trim().toUpperCase() : '';
                if (refText) refs.push(refText);
            });
            return refs;
        }

        function setAddMode(mode) {
            addMode = mode;
            const newBtn = document.getElementById('modeNewBtn');
            const existingBtn = document.getElementById('modeExistingBtn');
            const existingSection = document.getElementById('existingProductSection');
            const newFields = document.getElementById('newProductFields');

            if (mode === 'existing') {
                existingBtn.className = "py-1.5 px-3 rounded-md text-xs font-bold bg-blue-900 text-white transition";
                newBtn.className = "py-1.5 px-3 rounded-md text-xs font-bold text-gray-700 hover:bg-gray-200 transition";
                existingSection.classList.remove('hidden');
                newFields.classList.add('hidden');
            } else {
                newBtn.className = "py-1.5 px-3 rounded-md text-xs font-bold bg-blue-900 text-white transition";
                existingBtn.className = "py-1.5 px-3 rounded-md text-xs font-bold text-gray-700 hover:bg-gray-200 transition";
                existingSection.classList.add('hidden');
                newFields.classList.remove('hidden');
            }
        }

        function filterTable() {
            const query = document.getElementById('searchInput').value.toLowerCase();
            const category = document.getElementById('categoryFilter').value.toLowerCase();
            const rows = document.querySelectorAll('#stockTable tbody tr');

            rows.forEach(row => {
                if (!row.id || !row.id.startsWith('article-')) return;
                const text = row.innerText.toLowerCase();
                const rowCategory = row.children[2] ? row.children[2].innerText.toLowerCase() : '';
                const matchesQuery = text.includes(query);
                const matchesCategory = category === "" || rowCategory.includes(category);

                row.style.display = (matchesQuery && matchesCategory) ? "" : "none";
            });
        }

        function openAddModal() {
            document.getElementById('editingStockId').value = "";
            document.getElementById('modalTitle').innerText = "Ajouter un article";
            document.getElementById('addModeSwitch').classList.remove('hidden');
            document.getElementById('existingProductSelect').value = "";
            document.getElementById('modalRef').value = "";
            document.getElementById('modalName').value = "";
            document.getElementById('modalDescription').value = "";
            document.getElementById('modalQty').value = "";
            setAddMode('new');
            document.getElementById('stockModal').classList.remove('hidden');
        }

        function handleEditClick(btn) {
            openEditModal(
                btn.dataset.stockId,
                btn.dataset.nom,
                btn.dataset.ref,
                btn.dataset.description,
                btn.dataset.categorie,
                btn.dataset.quantite
            );
        }

        function openEditModal(stockId, name, ref, description, category, qty) {
            document.getElementById('editingStockId').value = stockId;
            document.getElementById('modalTitle').innerText = "Modifier l'article";
            document.getElementById('addModeSwitch').classList.add('hidden');
            document.getElementById('existingProductSection').classList.add('hidden');
            document.getElementById('newProductFields').classList.remove('hidden');
            document.getElementById('modalRef').value = ref;
            document.getElementById('modalName').value = name;
            document.getElementById('modalDescription').value = description || "";
            document.getElementById('modalCategory').value = category;
            document.getElementById('modalQty').value = qty;
            document.getElementById('stockModal').classList.remove('hidden');
        }

        function closeModal() {
            document.getElementById('stockModal').classList.add('hidden');
        }

        function handleDeleteClick(btn) {
            openDeleteModal(btn.dataset.stockId, btn.dataset.nom);
        }

        function openDeleteModal(stockId, name) {
            deletingStockId = stockId;
            document.getElementById('deleteItemName').innerText = name;
            document.getElementById('deleteModal').classList.remove('hidden');
        }

        function closeDeleteModal() {
            deletingStockId = null;
            document.getElementById('deleteModal').classList.add('hidden');
        }

        async function saveStockItem() {
            const stockId = document.getElementById('editingStockId').value;
            const rawQty = document.getElementById('modalQty').value.trim();

            if (!/^\d+$/.test(rawQty)) {
                alert("La quantité doit être un nombre entier positif (pas de signe négatif ni de décimales).");
                return;
            }
            const quantite = parseInt(rawQty, 10);

            const isEdit = Boolean(stockId);
            let url = isEdit ? `/stocks/${stockId}` : `/entrepots/${entrepotId}/stocks`;
            let method = isEdit ? 'PUT' : 'POST';
            let payload = {};

            if (!isEdit && addMode === 'existing') {
                const produitId = document.getElementById('existingProductSelect').value;
                if (!produitId) {
                    alert("Merci de sélectionner un article existant.");
                    return;
                }
                payload = {
                    mode: 'existing',
                    produit_id: parseInt(produitId, 10),
                    quantite
                };
            } else {
                const reference = document.getElementById('modalRef').value.trim().toUpperCase();
                const nom = document.getElementById('modalName').value.trim();
                const description = document.getElementById('modalDescription').value.trim();
                const categorie = document.getElementById('modalCategory').value;

                if (!refRegex.test(reference)) {
                    alert("La référence doit respecter exactement le format ART-xxxx (4 chiffres, ex. : ART-1234).");
                    return;
                }

                if (!isEdit) {
                    const existingRefs = getExistingReferences(null);
                    if (existingRefs.includes(reference)) {
                        alert("Cette référence est déjà affichée dans cet entrepôt : utilisez l’option « Article existant ».");
                        return;
                    }
                } else {
                    const existingRefs = getExistingReferences(stockId);
                    if (existingRefs.includes(reference)) {
                        alert("Cette référence est déjà utilisée par un autre article.");
                        return;
                    }
                }

                if (!nom) {
                    alert("Merci de renseigner le nom du produit.");
                    return;
                }

                payload = {
                    mode: 'new',
                    reference,
                    nom,
                    description,
                    categorie,
                    quantite
                };
            }

            const btn = document.getElementById('saveStockBtn');
            btn.disabled = true;

            try {
                const response = await fetch(url, {
                    method: method,
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: JSON.stringify(payload)
                });

                const data = await response.json();

                if (!response.ok) {
                    const firstError = data.errors
                        ? Object.values(data.errors).flat()[0]
                        : (data.message || "Erreur lors de l'enregistrement.");
                    alert(firstError);
                    btn.disabled = false;
                    return;
                }

                closeModal();
                window.location.reload();
            } catch (err) {
                alert("Erreur réseau lors de l'enregistrement.");
                btn.disabled = false;
            }
        }

        async function confirmDelete() {
            if (!deletingStockId) return;

            const btn = document.getElementById('confirmDeleteBtn');
            btn.disabled = true;

            try {
                const response = await fetch(`/stocks/${deletingStockId}`, {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken
                    }
                });

                const data = await response.json();

                if (!response.ok) {
                    alert(data.message || "Erreur lors de la suppression.");
                    btn.disabled = false;
                    return;
                }

                closeDeleteModal();
                window.location.reload();
            } catch (err) {
                alert("Erreur réseau lors de la suppression.");
                btn.disabled = false;
            }
        }

        function focusTargetArticle() {
            const hash = window.location.hash;
            if (!hash || !hash.startsWith('#article-')) return;

            const target = document.querySelector(hash);
            if (!target) return;

            target.scrollIntoView({ behavior: 'smooth', block: 'center' });
            target.classList.add('ring-2', 'ring-blue-900', 'bg-blue-50', 'transition', 'duration-500');

            setTimeout(() => {
                target.classList.remove('ring-2', 'ring-blue-900', 'bg-blue-50');
            }, 2500);
        }

        document.addEventListener('DOMContentLoaded', focusTargetArticle);
        window.addEventListener('hashchange', focusTargetArticle);
    </script>
@endsection
