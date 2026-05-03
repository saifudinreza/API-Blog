<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class PostController extends Controller
{
    public function index(Request $request)
    {
        $query = Post::with(['user', 'tags', 'comments']);

        // Search feature
        if ($request->has('search')) {
            $search = $request->search;
            $query->where('title', 'like', "%{$search}%")
                  ->orWhere('body', 'like', "%{$search}%");
        }

        // Filter by status if provided, else only show published
        if ($request->has('status')) {
            $query->where('status', $request->status);
        } else {
            $query->published();
        }

        $posts = $query->latest()->paginate(10);

        return response()->json([
            'success' => true,
            'message' => 'Posts retrieved successfully',
            'data' => $posts
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:255',
            'body' => 'required|string',
            'thumbnail' => 'nullable|string',
            'status' => 'nullable|in:draft,published',
            'tags' => 'nullable|array',
            'tags.*' => 'exists:tags,id'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'data' => $validator->errors()
            ], 422);
        }

        $post = Post::create([
            'user_id' => $request->user()->id,
            'title' => $request->title,
            'slug' => Str::slug($request->title) . '-' . uniqid(),
            'body' => $request->body,
            'thumbnail' => $request->thumbnail,
            'status' => $request->status ?? 'draft',
            'published_at' => ($request->status === 'published') ? now() : null,
        ]);

        if ($request->has('tags')) {
            $post->tags()->attach($request->tags);
        }

        return response()->json([
            'success' => true,
            'message' => 'Post created successfully',
            'data' => $post->load('tags')
        ], 201);
    }

    public function show($id)
    {
        $post = Post::with(['user', 'tags', 'comments.user'])->find($id);

        if (!$post) {
            return response()->json([
                'success' => false,
                'message' => 'Post not found',
                'data' => null
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Post retrieved successfully',
            'data' => $post
        ]);
    }

    public function update(Request $request, $id)
    {
        $post = Post::find($id);

        if (!$post) {
            return response()->json([
                'success' => false,
                'message' => 'Post not found',
                'data' => null
            ], 404);
        }

        // Auth check: user can only edit their own post
        if ($post->user_id !== $request->user()->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized action',
                'data' => null
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'title' => 'sometimes|required|string|max:255',
            'body' => 'sometimes|required|string',
            'thumbnail' => 'nullable|string',
            'status' => 'nullable|in:draft,published',
            'tags' => 'nullable|array',
            'tags.*' => 'exists:tags,id'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'data' => $validator->errors()
            ], 422);
        }

        if ($request->has('title')) {
            $post->title = $request->title;
            $post->slug = Str::slug($request->title) . '-' . uniqid();
        }
        if ($request->has('body')) {
            $post->body = $request->body;
        }
        if ($request->has('thumbnail')) {
            $post->thumbnail = $request->thumbnail;
        }
        if ($request->has('status')) {
            $post->status = $request->status;
            if ($request->status === 'published' && !$post->published_at) {
                $post->published_at = now();
            }
        }

        $post->save();

        if ($request->has('tags')) {
            $post->tags()->sync($request->tags);
        }

        return response()->json([
            'success' => true,
            'message' => 'Post updated successfully',
            'data' => $post->load('tags')
        ]);
    }

    public function destroy(Request $request, $id)
    {
        $post = Post::find($id);

        if (!$post) {
            return response()->json([
                'success' => false,
                'message' => 'Post not found',
                'data' => null
            ], 404);
        }

        // Auth check: user can only delete their own post
        if ($post->user_id !== $request->user()->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized action',
                'data' => null
            ], 403);
        }

        $post->delete();

        return response()->json([
            'success' => true,
            'message' => 'Post deleted successfully',
            'data' => null
        ]);
    }
}
