<?php

/*
 * Copyright (C) 2026 Deciso B.V.
 * All rights reserved.
 *
 * Redistribution and use in source and binary forms, with or without
 * modification, are permitted provided that the following conditions are met:
 *
 * 1. Redistributions of source code must retain the above copyright notice,
 *    this list of conditions and the following disclaimer.
 *
 * 2. Redistributions in binary form must reproduce the above copyright
 *    notice, this list of conditions and the following disclaimer in the
 *    documentation and/or other materials provided with the distribution.
 *
 * THIS SOFTWARE IS PROVIDED ``AS IS'' AND ANY EXPRESS OR IMPLIED WARRANTIES,
 * INCLUDING, BUT NOT LIMITED TO, THE IMPLIED WARRANTIES OF MERCHANTABILITY
 * AND FITNESS FOR A PARTICULAR PURPOSE ARE DISCLAIMED. IN NO EVENT SHALL THE
 * AUTHOR BE LIABLE FOR ANY DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY,
 * OR CONSEQUENTIAL DAMAGES (INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF
 * SUBSTITUTE GOODS OR SERVICES; LOSS OF USE, DATA, OR PROFITS; OR BUSINESS
 * INTERRUPTION) HOWEVER CAUSED AND ON ANY THEORY OF LIABILITY, WHETHER IN
 * CONTRACT, STRICT LIABILITY, OR TORT (INCLUDING NEGLIGENCE OR OTHERWISE)
 * ARISING IN ANY WAY OUT OF THE USE OF THIS SOFTWARE, EVEN IF ADVISED OF THE
 * POSSIBILITY OF SUCH DAMAGE.
 */

namespace tests\OPNsense\Unbound\Migrations;

use OPNsense\Unbound\Migrations\M1_0_17;

class MigrationTestNode
{
    public $uuid;
    public $hostname;
    public $domain;
    public $rr;
    public $local_zone_type;
    public $host;
    public $enabled;
    public $ttl;
    public $addptr;
    public $server;
    public $mxprio;
    public $mx;
    public $txtdata;

    public function __construct(array $values)
    {
        foreach ($values as $key => $value) {
            $this->$key = $value;
        }
    }

    public function getAttribute($name)
    {
        return $this->$name;
    }
}

class MigrationTestItems
{
    private $items;

    public function __construct(array $items)
    {
        $this->items = $items;
    }

    public function iterateItems()
    {
        return $this->items;
    }
}

class M1_0_17Test extends \PHPUnit\Framework\TestCase
{
    public function testMigratesEveryHostnameClassRecordTypeAndAliasCombination()
    {
        $hostnames = [
            'wildcard' => '*',
            'concrete' => 'api',
            'apex' => '',
        ];
        $alias_hostnames = [
            'wildcard' => '*',
            'concrete' => 'www',
            'inherited' => '',
        ];
        $record_types = ['A', 'AAAA', 'MX', 'TXT'];
        $record_data = [
            'A' => ['server' => '192.0.2.1'],
            'AAAA' => ['server' => '2001:db8::1'],
            'MX' => ['mxprio' => '10', 'mx' => 'mail.example.com'],
            'TXT' => ['txtdata' => 'test'],
        ];

        foreach ($hostnames as $host_name_case => $host_name) {
            foreach ($record_types as $record_type) {
                foreach ($alias_hostnames as $alias_name_case => $alias_name) {
                    $host = new MigrationTestNode(array_merge([
                        'uuid' => 'host-uuid',
                        'enabled' => '1',
                        'hostname' => $host_name,
                        'domain' => 'example.com',
                        'rr' => $record_type,
                        'ttl' => '3600',
                        'addptr' => '1',
                        'local_zone_type' => '',
                    ], $record_data[$record_type]));
                    $alias = new MigrationTestNode([
                        'enabled' => '1',
                        'host' => 'host-uuid',
                        'hostname' => $alias_name,
                        'domain' => 'example.net',
                        'local_zone_type' => '',
                    ]);

                    $model = new \stdClass();
                    $model->general = (object)['local_zone_type' => 'transparent'];
                    $model->hosts = (object)[
                        'host' => new MigrationTestItems([$host]),
                    ];
                    $model->aliases = (object)[
                        'alias' => new MigrationTestItems([$alias]),
                    ];

                    (new M1_0_17())->run($model);

                    $is_address_record = in_array($record_type, ['A', 'AAAA'], true);
                    $effective_alias_name = $alias_name !== '' ? $alias_name : $host_name;
                    $expected_host_zone_type = $host_name === '*' && $is_address_record ? 'redirect' : '';
                    $expected_alias_zone_type = $effective_alias_name === '*' && $is_address_record
                        ? 'redirect'
                        : '';
                    $case = "{$host_name_case}/{$record_type}/{$alias_name_case}";

                    $this->assertSame($expected_host_zone_type, $host->local_zone_type, "Host case {$case}");
                    $this->assertSame($expected_alias_zone_type, $alias->local_zone_type, "Alias case {$case}");
                    $this->assertSame('transparent', $model->general->local_zone_type, "Global zone type case {$case}");
                }
            }
        }
    }
}
