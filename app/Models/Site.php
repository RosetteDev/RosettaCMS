<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

use App\Models\Theme;

class Site extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'domain',
        'description',
        'timezone',
        'locale',
        'currency',
        'is_active',
        'home_post_id',
        'theme',
        'theme_options',
        'default_language_id',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Boot method to register model events
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($site) {
            if (empty($site->slug)) {
                $site->slug = Str::slug($site->name);
            }
        });
    }

    /**
     * Get the IP allow/block rules for the site.
     */
    public function ipRules()
    {
        return $this->hasMany(SiteIpRule::class);
    }

    public function redirects()
    {
        return $this->hasMany(Redirect::class);
    }

    /**
     * Get the posts for the site.
     */
    public function posts()
    {
        return $this->hasMany(Post::class);
    }

    /**
     * Get the media for the site.
     */
    public function media()
    {
        return $this->hasMany(Media::class);
    }

    /**
     * Get the taxonomies for the site.
     */
    public function taxonomies()
    {
        return $this->hasMany(Taxonomy::class);
    }

    /**
     * Get the settings for the site.
     */
    public function settings()
    {
        return $this->hasOne(SiteSetting::class);
    }

    /**
     * Get the users for the site.
     */
    public function users()
    {
        return $this->belongsToMany(User::class, 'site_user')->withTimestamps();
    }

    /** Only public pages owned by this site may be selected as a new homepage. */
    public function homepageChoices()
    {
        return $this->posts()->published()->where('post_type', 'page')->orderBy('title');
    }

    public function homepageRules(): array
    {
        return ['bail', 'nullable', 'integer', function ($attribute, $id, $fail) {
            if (!$this->homepageChoices()->whereKey($id)->exists()) {
                $fail('Choose a published page belonging to this site.');
            }
        }];
    }

    /**
     * Get the homepage post for the site.
     */
    public function homepage()
    {
        return $this->belongsTo(Post::class, 'home_post_id');
    }

    /**
     * Get the language this site defaults to.
     */
    public function defaultLanguage()
    {
        return $this->belongsTo(Language::class, 'default_language_id');
    }

    /**
     * The site's configured default language, falling back to the global
     * default when the site has not set one.
     */
    public function resolvedDefaultLanguage(): ?Language
    {
        return $this->defaultLanguage()->first() ?? Language::defaultLanguage();
    }

    /**
     * Get the theme options for the site.
     */
    public function getThemeOptionsAttribute()
    {
        return json_decode($this->attributes['theme_options'] ?? '[]', true);
    }

    /**
     * Get the active theme for the site.
     */
    public function getActiveThemeAttribute()
    {
        $slug = $this->theme ?? 'rosetta';
        $themeJsonPath = base_path("themes/{$slug}/theme.json");
        
        if (file_exists($themeJsonPath)) {
            $themeData = json_decode(file_get_contents($themeJsonPath), true);
            return array_merge($themeData, [
                'slug' => $slug,
                'options' => $this->theme_options ?? [],
            ]);
        }
        
        return [
            'name' => 'Rosetta',
            'slug' => 'rosetta',
            'version' => '1.0.0',
            'author' => 'Rosetta Dev Team',
            'options' => $this->theme_options ?? [],
        ];
    }
}
