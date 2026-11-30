<?php

namespace Tests\Unit;

use App\Services\Mentor\PromptRepository;
use InvalidArgumentException;
use Tests\TestCase;

class PromptRepositoryTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/prompts-'.uniqid();
        mkdir("{$this->dir}/greeting", recursive: true);
        file_put_contents("{$this->dir}/greeting/v1.md", "Version one\n");
        file_put_contents("{$this->dir}/greeting/v2.md", "Version two\n");
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob("{$this->dir}/greeting/*.md"));
        rmdir("{$this->dir}/greeting");
        rmdir($this->dir);
        parent::tearDown();
    }

    public function test_loads_the_configured_version(): void
    {
        config(['mentor.prompts.greeting' => 'v2']);

        $prompt = (new PromptRepository($this->dir))->get('greeting');

        $this->assertSame('v2', $prompt->version);
        $this->assertSame('Version two', $prompt->text);
    }

    public function test_unconfigured_prompt_fails_loudly(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new PromptRepository($this->dir))->get('missing');
    }

    public function test_version_must_look_like_a_version(): void
    {
        config(['mentor.prompts.greeting' => '../../.env']);

        $this->expectException(InvalidArgumentException::class);
        (new PromptRepository($this->dir))->get('greeting');
    }

    public function test_shipped_mentor_prompt_exists(): void
    {
        $this->assertNotSame('', (new PromptRepository)->get('mentor_chat')->text);
    }
}
