<?php

namespace Kirschbaum\PowerJoins\Tests;

use Kirschbaum\PowerJoins\Tests\Models\Comment;
use Kirschbaum\PowerJoins\Tests\Models\Group;
use Kirschbaum\PowerJoins\Tests\Models\Image;
use Kirschbaum\PowerJoins\Tests\Models\Post;
use Kirschbaum\PowerJoins\Tests\Models\Tag;
use Kirschbaum\PowerJoins\Tests\Models\User;

class HasManyDeepTest extends TestCase
{
    /** @test */
    public function test_join_has_many_deep_relationship()
    {
        // just making sure it runs fine
        User::joinRelationship('commentsThroughPostsDeep')->get();

        $query = User::joinRelationship('commentsThroughPostsDeep')->toSql();

        $this->assertQueryContains(
            'inner join "posts" on "users"."id" = "posts"."user_id"',
            $query
        );

        $this->assertQueryContains(
            'inner join "comments" on "posts"."id" = "comments"."post_id"',
            $query
        );
    }

    /** @test */
    public function test_join_has_many_deep_relationship_through_a_pivot_table()
    {
        // just making sure it runs fine
        User::joinRelationship('groupsThroughPostsDeep')->get();

        $query = User::joinRelationship('groupsThroughPostsDeep')->toSql();

        // one join per level: users -> posts -> post_groups (pivot) -> groups
        $this->assertQueryContains(
            'inner join "posts" on "users"."id" = "posts"."user_id"',
            $query
        );

        $this->assertQueryContains(
            'inner join "post_groups" on "posts"."id" = "post_groups"."post_id"',
            $query
        );

        $this->assertQueryContains(
            'inner join "groups" on "post_groups"."group_id" = "groups"."id"',
            $query
        );
    }

    /** @test */
    public function test_join_has_many_deep_relationship_brings_the_correct_results()
    {
        [$user1, $user2, $userWithoutPosts] = factory(User::class)->times(3)->create();
        $post1 = factory(Post::class)->create(['user_id' => $user1->id]);
        $post2 = factory(Post::class)->create(['user_id' => $user2->id]);
        factory(Comment::class)->times(2)->create(['post_id' => $post1->id, 'user_id' => $user1->id]);

        // only the comments belonging (deeply) to user1 should be joined
        $rows = User::joinRelationship('commentsThroughPostsDeep')->get();

        $this->assertCount(2, $rows);
        $this->assertTrue($rows->every(fn ($user) => $user->is($user1)));
    }

    /** @test */
    public function test_join_has_many_deep_relationship_through_pivot_brings_the_correct_results()
    {
        [$user1, $user2] = factory(User::class)->times(2)->create();
        $post1 = factory(Post::class)->create(['user_id' => $user1->id]);
        factory(Post::class)->create(['user_id' => $user2->id]);
        $group = factory(Group::class)->create();
        $post1->groups()->attach($group);

        $rows = User::joinRelationship('groupsThroughPostsDeep')->get();

        $this->assertCount(1, $rows);
        $this->assertTrue($rows->first()->is($user1));
    }

    /** @test */
    public function test_left_join_has_many_deep_relationship_keeps_records_without_matches()
    {
        [$user1, $userWithoutComments] = factory(User::class)->times(2)->create();
        $post1 = factory(Post::class)->create(['user_id' => $user1->id]);
        factory(Comment::class)->create(['post_id' => $post1->id, 'user_id' => $user1->id]);

        $innerJoin = User::joinRelationship('commentsThroughPostsDeep')->get();
        $leftJoin = User::leftJoinRelationship('commentsThroughPostsDeep')->get();

        $this->assertCount(1, $innerJoin);
        $this->assertCount(2, $leftJoin);
        $this->assertTrue($leftJoin->contains(fn ($user) => $user->is($userWithoutComments)));
    }

    /** @test */
    public function test_join_has_many_deep_relationship_respects_soft_deletes_on_through_models()
    {
        $user = factory(User::class)->create();
        $post = factory(Post::class)->create(['user_id' => $user->id]);
        factory(Comment::class)->create(['post_id' => $post->id, 'user_id' => $user->id]);

        $this->assertCount(1, User::joinRelationship('commentsThroughPostsDeep')->get());

        $query = User::joinRelationship('commentsThroughPostsDeep')->toSql();
        $this->assertQueryContains('"posts"."deleted_at" is null', $query);

        // soft deleting the "through" post removes the deep relationship
        $post->delete();

        $this->assertCount(0, User::joinRelationship('commentsThroughPostsDeep')->get());
    }

    /** @test */
    public function test_join_has_many_deep_relationship_with_a_callback()
    {
        [$user1, $user2] = factory(User::class)->times(2)->create();
        $post1 = factory(Post::class)->create(['user_id' => $user1->id]);
        $post2 = factory(Post::class)->create(['user_id' => $user2->id]);
        factory(Comment::class)->create(['post_id' => $post1->id, 'user_id' => $user1->id, 'body' => 'match']);
        factory(Comment::class)->create(['post_id' => $post2->id, 'user_id' => $user2->id, 'body' => 'other']);

        $rows = User::joinRelationship('commentsThroughPostsDeep', [
            'comments' => fn ($join) => $join->where('comments.body', 'match'),
        ])->get();

        $this->assertCount(1, $rows);
        $this->assertTrue($rows->first()->is($user1));
    }

    /** @test */
    public function test_join_has_many_deep_relationship_using_alias()
    {
        $user = factory(User::class)->create();
        $post = factory(Post::class)->create(['user_id' => $user->id]);
        factory(Comment::class)->times(2)->create(['post_id' => $post->id, 'user_id' => $user->id]);

        $query = User::joinRelationshipUsingAlias('commentsThroughPostsDeep');

        // every level of the deep relationship should be aliased
        $this->assertQueryContains('inner join "posts" as', $query->toSql());
        $this->assertQueryContains('inner join "comments" as', $query->toSql());

        // and it should still return the correct results
        $this->assertCount(2, $query->get());
    }

    /** @test */
    public function test_has_using_joins_on_has_many_deep_relationship()
    {
        [$user1, $user2, $userWithoutComments] = factory(User::class)->times(3)->create();
        $post1 = factory(Post::class)->create(['user_id' => $user1->id]);
        $post2 = factory(Post::class)->create(['user_id' => $user2->id]);
        factory(Comment::class)->create(['post_id' => $post1->id, 'user_id' => $user1->id]);
        factory(Comment::class)->create(['post_id' => $post2->id, 'user_id' => $user2->id]);

        // power joins should match the native "has" behaviour
        $this->assertCount(2, User::has('commentsThroughPostsDeep')->get());
        $this->assertCount(2, User::powerJoinHas('commentsThroughPostsDeep')->get());
    }

    /** @test */
    public function test_where_has_using_joins_on_has_many_deep_relationship()
    {
        [$user1, $user2] = factory(User::class)->times(2)->create();
        $post1 = factory(Post::class)->create(['user_id' => $user1->id]);
        $post2 = factory(Post::class)->create(['user_id' => $user2->id]);
        factory(Comment::class)->create(['post_id' => $post1->id, 'user_id' => $user1->id, 'body' => 'match']);
        factory(Comment::class)->create(['post_id' => $post2->id, 'user_id' => $user2->id, 'body' => 'other']);

        $closure = fn ($query) => $query->where('body', 'match');

        $this->assertCount(1, User::whereHas('commentsThroughPostsDeep', $closure)->get());
        $this->assertCount(1, User::powerJoinWhereHas('commentsThroughPostsDeep', [
            'comments' => fn ($query) => $query->where('comments.body', 'match'),
        ])->get());
    }

    /** @test */
    public function test_doesnt_have_using_joins_on_has_many_deep_relationship()
    {
        [$user1, $userWithoutComments] = factory(User::class)->times(2)->create();
        $post1 = factory(Post::class)->create(['user_id' => $user1->id]);
        factory(Comment::class)->create(['post_id' => $post1->id, 'user_id' => $user1->id]);

        $this->assertCount(1, User::doesntHave('commentsThroughPostsDeep')->get());
        $this->assertCount(1, User::powerJoinDoesntHave('commentsThroughPostsDeep')->get());

        $this->assertTrue(
            User::powerJoinDoesntHave('commentsThroughPostsDeep')->first()->is($userWithoutComments)
        );
    }

    /** @test */
    public function test_join_has_many_deep_relationship_with_a_closure_applies_it_to_the_first_table()
    {
        $user = factory(User::class)->create();
        $published = factory(Post::class)->create(['user_id' => $user->id, 'published' => true]);
        $draft = factory(Post::class)->create(['user_id' => $user->id, 'published' => false]);
        factory(Comment::class)->create(['post_id' => $published->id, 'user_id' => $user->id]);
        factory(Comment::class)->create(['post_id' => $draft->id, 'user_id' => $user->id]);

        $query = User::joinRelationship('commentsThroughPostsDeep', fn ($join) => $join->where('posts.published', true));

        $this->assertCount(1, $query->get());
    }

    /** @test */
    public function test_an_or_in_a_callback_does_not_bypass_the_deep_relationship()
    {
        [$user1, $user2] = factory(User::class)->times(2)->create();
        $post = factory(Post::class)->create(['user_id' => $user1->id]);
        factory(Post::class)->create(['user_id' => $user2->id]);
        factory(Comment::class)->create(['post_id' => $post->id, 'user_id' => $user1->id, 'body' => 'second']);

        $rows = User::joinRelationship('commentsThroughPostsDeep', [
            'comments' => fn ($join) => $join->where('comments.body', 'first')->orWhere('comments.body', 'second'),
        ])->get();

        $this->assertCount(1, $rows);
        $this->assertTrue($rows->first()->is($user1));
    }

    /** @test */
    public function test_has_many_deep_relationship_keeps_conditions_on_several_tables()
    {
        $user = factory(User::class)->create();
        $published = factory(Post::class)->create(['user_id' => $user->id, 'published' => true]);
        $draft = factory(Post::class)->create(['user_id' => $user->id, 'published' => false]);
        foreach ([$published, $draft] as $post) {
            factory(Comment::class)->create(['post_id' => $post->id, 'user_id' => $user->id, 'approved' => true]);
            factory(Comment::class)->create(['post_id' => $post->id, 'user_id' => $user->id, 'approved' => false]);
        }

        $this->assertCount(1, $user->approvedCommentsThroughPublishedPostsDeep);
        $this->assertCount(1, User::joinRelationship('approvedCommentsThroughPublishedPostsDeep')->get());
        $this->assertCount(1, User::joinRelationshipUsingAlias('approvedCommentsThroughPublishedPostsDeep')->get());
    }

    /** @test */
    public function test_has_many_deep_relationship_respects_morph_types()
    {
        $user = factory(User::class)->create();
        $post = factory(Post::class)->create(['user_id' => $user->id]);
        factory(Image::class)->create(['imageable_id' => $post->id, 'imageable_type' => Post::class]);
        factory(Image::class)->create(['imageable_id' => $post->id, 'imageable_type' => User::class]);

        $this->assertCount(1, $user->imagesThroughPostsDeep);
        $this->assertCount(1, User::joinRelationship('imagesThroughPostsDeep')->get());
        $this->assertCount(1, User::joinRelationshipUsingAlias('imagesThroughPostsDeep')->get());
        $this->assertCount(1, User::joinRelationship('imagesThroughPostsDeep', disableExtraConditions: true)->get());
    }

    /** @test */
    public function test_has_many_deep_relationship_respects_morph_types_of_a_pivot_table()
    {
        $tag = factory(Tag::class)->create();
        $post = factory(Post::class)->create();
        $comment = factory(Comment::class)->create(['post_id' => $post->id, 'user_id' => $post->user_id]);
        $tag->posts()->attach($post);

        $otherTag = factory(Tag::class)->create();
        $otherTag->comments()->attach($comment);

        $this->assertSame([$tag->id], Tag::joinRelationship('commentsThroughPostsDeep')->pluck('tags.id')->all());
        $this->assertSame([$tag->id], Tag::joinRelationshipUsingAlias('commentsThroughPostsDeep')->pluck('tags.id')->all());
    }

    /** @test */
    public function test_has_many_deep_relationship_can_be_joined_twice_with_another_alias_for_the_last_table()
    {
        $user = factory(User::class)->create();
        $post = factory(Post::class)->create(['user_id' => $user->id]);
        $post->groups()->attach(factory(Group::class)->create());

        $aliases = fn (string $suffix) => [
            'posts' => fn ($join) => $join->as('p'.$suffix),
            'post_groups' => fn ($join) => $join->as('pg'.$suffix),
            'groups' => fn ($join) => $join->as('g'.$suffix),
        ];

        $query = User::joinRelationship('groupsThroughPostsDeep', $aliases('1'))
            ->joinRelationship('groupsThroughPostsDeep', $aliases('2'));

        $this->assertCount(6, $query->getQuery()->joins);
        $this->assertCount(1, $query->get());

        // Joining it again with the same aliases reuses the joins.
        $query->joinRelationship('groupsThroughPostsDeep', $aliases('2'));
        $this->assertCount(6, $query->getQuery()->joins);

        // The alias of each table makes it another join, also when only the last one is different.
        $query->joinRelationship('groupsThroughPostsDeep', [...$aliases('1'), 'groups' => fn ($join) => $join->as('g3')]);
        $this->assertCount(9, $query->getQuery()->joins);
    }

    /** @test */
    public function test_join_has_many_deep_relationship_after_an_aliased_relationship()
    {
        [$author, $commenter] = factory(User::class)->times(2)->create();
        $post = factory(Post::class)->create(['user_id' => $author->id]);
        factory(Comment::class)->create(['post_id' => $post->id, 'user_id' => $commenter->id]);

        $rows = Post::joinRelationshipUsingAlias('user.commentsThroughPostsDeep')->get();

        $this->assertCount(1, $rows);
        $this->assertTrue($rows->first()->is($post));
    }
}
