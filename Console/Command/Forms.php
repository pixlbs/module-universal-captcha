<?php

/**
 * eWings eCommerce - https://ewings.be
 * Copyright © eWings eCommerce. All rights reserved.
 * This product is licensed per Magento install and only valid for eWings Customers.
 */
declare(strict_types=1);

namespace PixelLabs\UniversalCaptcha\Console\Command;

use Magento\Framework\HTTP\Client\Curl;
use PixelLabs\UniversalCaptcha\Model\Form\FormRegistry;
use PixelLabs\UniversalCaptcha\Model\Form\FormScanner;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Lists the protected forms (bin/magento universal-captcha:forms), or, with --scan, the forms a page posts and an
 * etc/universal_captcha.xml snippet for each one no declared form covers.
 */
class Forms extends Command
{
    public function __construct(
        private readonly FormRegistry $formRegistry,
        private readonly FormScanner $formScanner,
        private readonly Curl $curl
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('universal-captcha:forms')
            ->setDescription('Lists the forms Universal Captcha protects, or the forms a page posts (--scan)')
            ->addOption('scan', null, InputOption::VALUE_REQUIRED, 'A storefront page URL to look for forms on');
        parent::configure();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $url = (string) $input->getOption('scan');

        return $url !== '' ? $this->scan($url, $output) : $this->list($output);
    }

    private function list(OutputInterface $output): int
    {
        $table = new Table($output);
        $table->setHeaders(['Form', 'Area', 'Enabled', 'Selector', 'Protected requests']);
        foreach ($this->formRegistry->getAllForms() as $form) {
            $requests = array_map('strval', $form->getRequests());
            $table->addRow([
                $form->getId(),
                $form->getArea(),
                $form->isEnabled() ? 'yes' : 'no',
                $form->getSelector(),
                $requests !== [] ? implode("\n", $requests) : '<comment>none: marker only</comment>',
            ]);
        }
        $table->render();

        return Command::SUCCESS;
    }

    private function scan(string $url, OutputInterface $output): int
    {
        $this->curl->setOptions([CURLOPT_FOLLOWLOCATION => true]);
        $this->curl->setTimeout(15);
        $this->curl->get($url);
        if ($this->curl->getStatus() >= 400 || $this->curl->getBody() === '') {
            $output->writeln(\sprintf('<error>%s answered %d.</error>', $url, $this->curl->getStatus()));

            return Command::FAILURE;
        }

        $forms = $this->formScanner->scan($this->curl->getBody(), $url);
        if ($forms === []) {
            $output->writeln('No form posts on this page.');

            return Command::SUCCESS;
        }
        foreach ($forms as $form) {
            $output->writeln(\sprintf('<info>%s</info> posts to %s', $form['selector'], $form['action']));
            if ($form['covered_by'] !== null) {
                $output->writeln(\sprintf('  covered by %s (%s)', $form['covered_by'], (string) $form['route']));
                continue;
            }
            $output->writeln('  not covered; to protect it, in a module\'s etc/universal_captcha.xml:');
            $output->writeln(preg_replace('/^/m', '    ', $form['suggestion']) ?? '');
        }

        return Command::SUCCESS;
    }
}
