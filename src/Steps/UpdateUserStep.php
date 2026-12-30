<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Steps;

use aodihis\craftpipeline\Data\FieldValueCast;
use aodihis\craftpipeline\Data\RunContext;
use aodihis\craftpipeline\Data\UserUpdatePreview;
use aodihis\craftpipeline\Data\UserUpdateSpec;
use aodihis\craftpipeline\Services\Twig;
use aodihis\craftpipeline\Services\UserWriter;
use CraftCms\Cms\User\Elements\User;
use InvalidArgumentException;

/**
 * Updates an existing Craft user's profile names, custom fields, groups or account status.
 */
final class UpdateUserStep extends BaseStep
{
    public function __construct(
        private readonly Twig $twig,
        private readonly UserWriter $writer,
    ) {}

    public static function type(): string
    {
        return 'updateUser';
    }

    public static function label(): string
    {
        return 'Update user';
    }

    public function run(RunContext $context, array $settings): array
    {
        $user = $this->resolveTarget($settings['user'] ?? null, $context);
        $spec = UserUpdateSpec::parse($settings, $user, $context, $this->twig);

        return $context->dryRun ? UserUpdatePreview::for($user, $spec) : $this->writer->apply($user, $spec);
    }

    private function resolveTarget(mixed $value, RunContext $context): User
    {
        $id = $this->resolveTargetId($value, $context);
        $user = User::find()->id($id)->status(null)->withGroups()->one();

        return $user instanceof User ? $user : throw new InvalidArgumentException("User #{$id} was not found.");
    }

    private function resolveTargetId(mixed $value, RunContext $context): int
    {
        $raw = is_string($value) ? trim($value) : $value;

        if (in_array($raw, [null, ''], strict: true)) {
            $triggerUser = $context->triggerData['user'] ?? null;

            $fallback = match (true) {
                $triggerUser instanceof User => FieldValueCast::positiveInt($triggerUser->id),
                is_array($triggerUser) => FieldValueCast::positiveInt($triggerUser['id'] ?? null),
                default => FieldValueCast::positiveInt($context->triggerData['userId'] ?? null),
            };

            return $fallback ?? throw new InvalidArgumentException('Target user ID is required.');
        }

        $rendered = is_string($raw) ? trim($this->twig->render($raw, $context)) : $raw;

        return (
            FieldValueCast::positiveInt($rendered) ?? throw new InvalidArgumentException(
                'Target user ID must be a positive integer.',
            )
        );
    }
}
