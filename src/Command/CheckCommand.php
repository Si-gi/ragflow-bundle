<?php

declare(strict_types=1);

namespace SiGi\RagflowBundle\Command;

use SiGi\Ragflow\CatalogClientInterface;
use SiGi\Ragflow\ConversationClientInterface;
use SiGi\Ragflow\Exception\RagflowException;
use SiGi\Ragflow\Model\Reference;
use SiGi\Ragflow\Model\StreamEvent;
use SiGi\RagflowBundle\Assistant\AssistantDefinition;
use SiGi\RagflowBundle\Assistant\AssistantRegistry;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'si-gi:ragflow:check', description: 'Checks the RAGFlow connection and the configured assistants, optionally asks a question.')]
final class CheckCommand extends Command
{
    public function __construct(
        private readonly CatalogClientInterface $catalog,
        private readonly ConversationClientInterface $conversations,
        private readonly AssistantRegistry $assistants,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('ask', null, InputOption::VALUE_REQUIRED, 'Question to send')
            ->addOption('assistant', 'a', InputOption::VALUE_REQUIRED, 'Configured assistant name (default: default_assistant)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $chats = $this->catalog->listChats(['page_size' => 100]);
        } catch (RagflowException $e) {
            $io->error('Connection to RAGFlow failed: '.$e->getMessage());

            return Command::FAILURE;
        }

        try {
            $agents = $this->catalog->listAgents(['page_size' => 100]);
        } catch (RagflowException $e) {
            $io->note('Could not list agents: '.$e->getMessage());
            $agents = [];
        }

        $io->section('Available in RAGFlow');
        $rows = [];
        foreach ($chats as $chat) {
            $rows[] = ['chat', $this->str($chat['id'] ?? null), $this->str($chat['name'] ?? null)];
        }
        foreach ($agents as $agent) {
            $rows[] = ['agent', $this->str($agent['id'] ?? null), $this->str($agent['title'] ?? $agent['name'] ?? null)];
        }
        $io->table(['type', 'id', 'name'], $rows);

        $known = array_column($rows, 1);
        $io->section('Configured assistants');
        $io->table(['name', 'type', 'id', 'status'], array_map(
            static fn (AssistantDefinition $d): array => [$d->name, $d->assistant->type->value, $d->assistant->id, \in_array($d->assistant->id, $known, true) ? '<info>OK</info>' : '<comment>not found</comment>'],
            array_values($this->assistants->all()),
        ));

        $question = $input->getOption('ask');
        if (\is_string($question) && '' !== $question) {
            $name = $input->getOption('assistant');

            return $this->ask($io, $output, \is_string($name) ? $name : null, $question);
        }

        $io->success('RAGFlow is reachable.');

        return Command::SUCCESS;
    }

    private function ask(SymfonyStyle $io, OutputInterface $output, ?string $name, string $question): int
    {
        $definition = $this->assistants->get($name);
        $io->section(\sprintf('Asking "%s"', $definition->name));

        try {
            foreach ($this->conversations->stream($definition->assistant, $question) as $event) {
                if (StreamEvent::DELTA === $event->type) {
                    $output->write($event->content);
                } elseif (StreamEvent::REPLACE === $event->type) {
                    $output->write("\n[...] ".$event->content);
                } else {
                    $io->newLine(2);
                    $sources = array_map(static fn (Reference $r): string => $r->documentName, $event->references);
                    $io->comment(\sprintf('session: %s — sources: %s', $event->sessionId ?? '-', implode(', ', $sources) ?: '-'));
                }
            }
        } catch (RagflowException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    private function str(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '?';
    }
}
