<?php

namespace Kirschbaum\PowerJoins\Tests\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Staudenmeir\EloquentHasManyDeep\HasManyDeep;
use Staudenmeir\EloquentHasManyDeep\HasRelationships;

class Tag extends Model
{
    use HasRelationships;

    /** @var string */
    protected $table = 'tags';

    public function posts(): MorphToMany
    {
        return $this->morphedByMany(Post::class, 'taggable');
    }

    public function comments(): MorphToMany
    {
        return $this->morphedByMany(Comment::class, 'taggable');
    }

    /**
     * Deep relationship through a polymorphic pivot: tags -> taggables (pivot) -> posts -> comments.
     */
    public function commentsThroughPostsDeep(): HasManyDeep
    {
        return $this->hasManyDeepFromRelations($this->posts(), (new Post())->comments());
    }
}
