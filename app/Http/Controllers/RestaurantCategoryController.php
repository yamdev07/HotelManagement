<?php

namespace App\Http\Controllers;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RestaurantCategoryController extends Controller
{
    public function index()
    {
        $categories = Category::withCount('menus')->orderBy('name')->get();

        return view('restaurant.categories.index', compact('categories'));
    }

    public function store(Request $request)
    {
        $hotelId = auth()->user()->hotel_id;

        $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('categories', 'name')->where('hotel_id', $hotelId)],
        ]);

        Category::create([
            'name' => $request->name,
            'slug' => $this->uniqueSlug($request->name, $hotelId),
            'hotel_id' => $hotelId,
        ]);

        return redirect()->back()->with('success', 'Catégorie ajoutée avec succès.');
    }

    public function update(Request $request, $id)
    {
        $category = Category::findOrFail($id);
        $hotelId = auth()->user()->hotel_id;

        $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('categories', 'name')->where('hotel_id', $hotelId)->ignore($id)],
        ]);

        $category->update([
            'name' => $request->name,
            'slug' => $this->uniqueSlug($request->name, $hotelId, $category->id),
        ]);

        return redirect()->back()->with('success', 'Catégorie mise à jour avec succès.');
    }

    public function destroy($id)
    {
        $category = Category::findOrFail($id);
        $category->delete();

        return redirect()->back()->with('success', 'Catégorie supprimée avec succès.');
    }

    /**
     * Génère un slug unique pour l'hôtel donné.
     *
     * L'unicité du slug est désormais scopée par hôtel (hotel_id, slug).
     * Deux noms distincts peuvent produire le même slug selon la collation
     * de la base ; on ajoute donc un suffixe numérique si nécessaire pour
     * éviter toute violation de contrainte.
     */
    private function uniqueSlug(string $name, int $hotelId, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'categorie';
        $slug = $base;
        $suffix = 2;

        while (
            Category::where('hotel_id', $hotelId)
                ->where('slug', $slug)
                ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
