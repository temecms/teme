<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Toolbox;

use Closure;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ContentWriter;
use Teme\Contracts\Content\NewItem;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Http\OutboundHttp;
use Teme\Contracts\Plugins\Plugin;
use Teme\Contracts\Tools\HasTools;
use Teme\Contracts\Tools\ToolCall;
use Teme\Contracts\Tools\ToolChange;
use Teme\Contracts\Tools\ToolHandler;
use Teme\Contracts\Tools\ToolPreview;
use Teme\Contracts\Tools\ToolResult;
use Throwable;

/**
 * A fixture plugin that offers four tools on the management API. Its notes
 * live in a table the tests make, toolbox_notes. A test may change what any
 * tool's preview or run does, and reads every call each received.
 */
final class Toolbox implements HasTools, Plugin
{
    /** @var array<string, Closure(ToolCall, self): ToolPreview> what a tool's preview does, by id, when a test changes it */
    public static array $previews = [];

    /** @var array<string, Closure(ToolCall, self): ToolResult> what a tool's run does, by id, when a test changes it */
    public static array $runs = [];

    /** @var array<string, mixed>|null the tools it hands over, when a test changes them */
    public static ?array $tools = null;

    /** @var list<array{0: string, 1: string, 2: ToolCall}> each call: preview or run, the tool's id, the call */
    public static array $calls = [];

    /** How many times Teme asked for the tools. */
    public static int $asked = 0;

    /** What tools() throws, when a test makes it fail. */
    public static ?Throwable $failing = null;

    public function __construct(public ContentWriter $writer, public OutboundHttp $http, public ContentReader $reader) {}

    public static function reset(): void
    {
        self::$previews = [];
        self::$runs = [];
        self::$tools = null;
        self::$calls = [];
        self::$asked = 0;
        self::$failing = null;
    }

    public function register(Hooks $hooks): void {}

    /**
     * @return array<string, ToolHandler>
     */
    public function tools(): array
    {
        self::$asked++;

        if (self::$failing !== null) {
            throw self::$failing;
        }

        /** @var array<string, ToolHandler> */
        return self::$tools ?? [
            'count-notes' => new ReadingTool($this, 'count-notes', fn (ToolCall $call): ToolResult => new ToolResult('Counted the notes.', ['count' => DB::table('toolbox_notes')->count()])),
            'add-note' => new WritingTool(
                $this,
                'add-note',
                fn (ToolCall $call): ToolPreview => new ToolPreview('Adds one note.', [new ToolChange(ToolChange::CREATE, 'A note: '.$call->input['text'])]),
                fn (ToolCall $call): ToolResult => new ToolResult('Added a note.', ['id' => (int) DB::table('toolbox_notes')->insertGetId(['text' => $call->input['text']])]),
            ),
            'draft-post' => new WritingTool(
                $this,
                'draft-post',
                fn (ToolCall $call): ToolPreview => new ToolPreview('Drafts one post.', [new ToolChange(ToolChange::CREATE, 'A draft post: '.$call->input['title'])]),
                fn (ToolCall $call, self $plugin): ToolResult => new ToolResult('Drafted a post.', ['id' => $plugin->writer->create(new NewItem('post', (string) $call->input['title'], ['type' => 'doc', 'content' => []]), $call->personId)->id]),
            ),
            'clear-notes' => new WritingTool(
                $this,
                'clear-notes',
                fn (ToolCall $call): ToolPreview => new ToolPreview('Removes every note.', [new ToolChange(ToolChange::DELETE, DB::table('toolbox_notes')->count().' notes')]),
                fn (ToolCall $call): ToolResult => new ToolResult('Removed every note.', ['removed' => DB::table('toolbox_notes')->delete()]),
            ),
        ];
    }
}
