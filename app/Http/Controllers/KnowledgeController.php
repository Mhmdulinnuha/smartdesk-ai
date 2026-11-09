<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\KnowledgeArticle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;


class KnowledgeController extends Controller
{
    public function index(Request $request): View
    {
        $query = KnowledgeArticle::with(['category', 'author'])->where('is_published', true);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('content', 'like', "%{$search}%");
            });
        }

        if ($categoryId = $request->input('category_id')) {
            $query->where('category_id', $categoryId);
        }

        $articles = $query->latest()->paginate(9)->withQueryString();
        $categories = Category::all();

        return view('knowledge.index', compact('articles', 'categories'));
    }

    public function show(KnowledgeArticle $article): View
    {
        $article->increment('views_count');
        $article->load(['category', 'author']);

        $relatedArticles = KnowledgeArticle::where('category_id', $article->category_id)
        ->where('id', '!=', $article->id)
        ->where('is_published', true)
        ->take(3)
        ->get();

        return view('knowledge.show', compact('article', 'relatedArticles'));
    }

    public function create(): View
    {
        if (!Auth::user()->isEmployee()) {
            abort(403, 'Hanya Teknisi dan Admin yang dapat membuat panduan.');
        }

        $categories = Category::all();

        return view('knowledge.create', compact('categories'));
    }

    public function store(Request $request): RedirectResponse
    {
        if (!Auth::user()->isEmployee()) {
            abort(403);
        }

        $validated = $request->validate([
            'title' => ['required|string|max:255'],
            'category_id' => ['required|exists:categories,id'],
            'content' => ['required|string|min:20'],
        ]);

        $slug = Str::slug($validated['title']).'-'.Str::random(5);

        $article = KnowledgeArticle::create([
            'title' => $validated['title'],
            'slug' => $slug,
            'category_id' => $validated['category_id'],
            'created_by' => Auth::id(),
            'content' =>$validated['content'],
            'is_published' => true,
        ]);

        return redirect()->route('knowledge.show', $article)->with('success', 'Artikel panduan SOP berhasil diterbitkan!');


    }

}
