"""Exercise the installer with fake packages/services; never run real apt."""
import json
import os
from pathlib import Path
import subprocess
import tempfile
import unittest


REPO = Path(__file__).resolve().parents[2]


class PhpPackageUpgradeTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(prefix='fspbx-php-upgrade-')
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.bin = self.root / 'bin'
        self.bin.mkdir()
        source = (REPO / 'install/install_php.sh').read_text()
        # Override only the fixture OS and privilege check. Run the real mode
        # dispatcher and upgrade function with every mutating command stubbed.
        source = source.replace('. /etc/os-release', '. "$PHP_TEST_OS_RELEASE"')
        source = source.replace('# ---------------- MAIN ----------------',
                                'require_root() { :; }\n# ---------------- MAIN ----------------')
        self.script = self.root / 'install_php.sh'
        self.script.write_text(source)
        self.os_release = self.root / 'os-release'
        self.os_release.write_text('ID=debian\nVERSION_ID=12\n')
        self.state = {
            'installed': {name: '8.4.28-1' for name in
                          ('php8.4-cli', 'php8.4-fpm', 'php8.4-common', 'php8.4-opcache', 'php8.4-pgsql')},
            'candidate': '8.4.29-1+debsuryorg12.1+1',
        }
        self.state['installed']['php8.4-redis'] = '6.3.0-1'
        stub = self.bin / 'stub'
        stub.write_text('''#!/usr/bin/python3
import json, os, pathlib, subprocess, sys
root = pathlib.Path(os.environ['PHP_TEST_ROOT'])
state = json.loads((root / 'state.json').read_text())
name = pathlib.Path(sys.argv[0]).name
args = sys.argv[1:]
with (root / 'commands.jsonl').open('a') as log:
    log.write(json.dumps([name, *args]) + '\\n')
if name == 'dpkg-query':
    package = args[-1]
    if package == 'php8.4*':
        assert '${source:Package}' in args[1]
        for package in state['installed']:
            source = 'php-redis' if package == 'php8.4-redis' else 'php8.4'
            print(f'installed\\t{package}\\t{source}')
        print('config-files\\tphp8.4-xml\\tphp8.4')
    elif package not in state['installed']:
        sys.exit(1)
    elif 'Status-Status' in args[1]:
        print('installed', end='')
    else:
        print(state['installed'][package], end='')
elif name == 'dpkg':
    assert args[0] == '--compare-versions'
    sys.exit(subprocess.run(['/usr/bin/dpkg', *args]).returncode)
elif name == 'apt-cache':
    print('  Candidate: ' + state.get('candidates', {}).get(args[-1], state['candidate']))
elif name == 'apt-get':
    assert os.environ['DEBIAN_FRONTEND'] == 'noninteractive'
    if 'update' in args or '--only-upgrade' in args:
        assert os.environ['NEEDRESTART_MODE'] == 'l'
    if 'update' in args:
        sys.exit(state.get('refresh_error', 0))
    assert 'install' in args, args
    if state.get('install_error'):
        sys.exit(state['install_error'])
    if not state.get('no_upgrade'):
        for package in args:
            if package.startswith('php8.4') and ('--only-upgrade' not in args or package in state['installed']):
                state['installed'][package] = state['candidate']
        (root / 'state.json').write_text(json.dumps(state))
elif name in ('php8.4', 'php'):
    key = 'default_cli_version' if name == 'php' else 'cli_version'
    cli = state.get(key, state['installed']['php8.4-cli'].split('-')[0])
    args[1] = args[1].replace('PHP_VERSION', json.dumps(cli))
    os.execv('/usr/bin/php', ['php', '-n', *args])
elif name == 'php-fpm8.4':
    if '-v' in args:
        print('PHP ' + state.get('fpm_version', state['installed']['php8.4-fpm'].split('-')[0]) + ' (fpm-fcgi)')
    else:
        assert args == ['-t'], args
        sys.exit(state.get('config_error', 0))
elif name == 'systemctl':
    if args == ['is-active', '--quiet', 'fspbx-sip-firewall.service']:
        sys.exit(state.get('sip_firewall_status', 4))
    if args == ['try-restart', 'fspbx-sip-firewall.service']:
        sys.exit(state.get('sip_firewall_restart_error', 0))
    assert args in (['restart', 'php8.4-fpm'], ['is-active', '--quiet', 'php8.4-fpm']), args
    sys.exit(state.get('restart_error' if args[0] == 'restart' else 'active_error', 0))
elif name == 'update-alternatives':
    assert args[0] == '--set'
else:
    sys.exit('Unexpected command: ' + name + ' ' + repr(args))
''')
        stub.chmod(0o755)
        for command in ('apt-get', 'apt-cache', 'dpkg-query', 'dpkg', 'systemctl', 'service',
                        'php8.4', 'php', 'php-fpm8.4', 'curl', 'wget', 'gpg', 'mkdir', 'mv',
                        'ln', 'chmod', 'update-alternatives'):
            (self.bin / command).symlink_to(stub)

    def run_upgrade(self, expected=0, argument='--upgrade-only'):
        (self.root / 'state.json').write_text(json.dumps(self.state))
        log = self.root / 'commands.jsonl'
        log.write_text('')
        result = subprocess.run(
            ['bash', str(self.script), *([argument] if argument else [])],
            env={**os.environ, 'PATH': f'{self.bin}:/usr/bin:/bin',
                 'PHP_TEST_ROOT': str(self.root), 'PHP_TEST_OS_RELEASE': str(self.os_release)},
            text=True, capture_output=True, timeout=10,
        )
        self.assertEqual(result.returncode, expected, result.stdout + result.stderr)
        self.commands = [json.loads(line) for line in log.read_text().splitlines()]
        return result.stdout + result.stderr

    def prepare_fresh_install(self):
        # Stub host configuration and repository setup, retaining the real
        # fresh-install dispatch, APT request, version checks and service calls.
        self.script.write_text(self.script.read_text().replace('# ---------------- MAIN ----------------', '''
has_cmd() {
  if [[ "$1" == php8.4 && ! -e "$PHP_TEST_ROOT/preinstalled" ]]; then return 1; fi
  command -v "$1" >/dev/null
}
normalize_sury_repo() { echo "Set up PHP repository"; }
apply_fspbx_php84_ini_overrides() { :; }
ensure_systemd_fspbx_override_php84() { :; }
install_esl_php84_via_installer() { echo "Set up ESL"; }
'''))

    def test_fresh_install_selects_and_verifies_the_default_cli_and_fpm(self):
        self.prepare_fresh_install()
        for preinstalled in (False, True):
            with self.subTest(preinstalled=preinstalled):
                if preinstalled:
                    (self.root / 'preinstalled').touch()
                else:
                    self.state['installed'] = {}
                output = self.run_upgrade(argument=None)
                self.assertEqual('Set up PHP repository' in output, not preinstalled)
                self.assertIn('PHP CLI 8.4.29, FPM 8.4.29', output)
                self.assertIn('Set up ESL', output)
                self.assertIn(['update-alternatives', '--set', 'php', '/usr/bin/php8.4'], self.commands)
                self.assertIn(['systemctl', 'restart', 'php8.4-fpm'], self.commands)
                self.state['installed'] = {'php8.4-cli': '8.4.28-1', 'php8.4-fpm': '8.4.28-1'}

    def test_fresh_install_stops_before_installing_an_old_candidate(self):
        self.prepare_fresh_install()
        self.state['candidates'] = {'php8.4-fpm': '8.4.28-1'}
        output = self.run_upgrade(1, argument=None)
        self.assertIn('php8.4-fpm: candidate 8.4.28-1 does not provide PHP 8.4.29', output)
        self.assertFalse(any(cmd[0] == 'apt-get' and 'install' in cmd for cmd in self.commands))
        self.assertNotIn('Set up ESL', output)

    def test_fresh_install_rejects_an_old_fpm_or_incorrect_default_cli_after_install(self):
        self.prepare_fresh_install()
        for key, version in (('fpm_version', '8.4.28'), ('default_cli_version', '8.4.28'),
                             ('default_cli_version', '8.6.0')):
            with self.subTest(key=key, version=version):
                self.state[key] = version
                output = self.run_upgrade(1, argument=None)
                self.assertIn('Fresh installations require PHP 8.4', output)
                self.assertFalse(any(cmd[0] == 'systemctl' for cmd in self.commands))
                self.assertNotIn('Set up ESL', output)
                del self.state[key]

    def test_upgrades_debian_12_and_13_using_existing_packages(self):
        for release, version in ((12, '8.4.29-1+debsuryorg12.1+1'),
                                 (13, '8.4.29-1+debsuryorg13.1+1')):
            with self.subTest(release=release):
                self.os_release.write_text(f'ID=debian\nVERSION_ID={release}\n')
                self.state['candidate'] = version
                output = self.run_upgrade()
                self.assertIn('PHP security update verified', output)
                installs = [cmd for cmd in self.commands if cmd[0] == 'apt-get' and 'install' in cmd]
                self.assertEqual(len(installs), 1)
                command = installs[0]
                self.assertIn('--only-upgrade', command)
                self.assertIn('--no-remove', command)
                self.assertIn('Dpkg::Options::=--force-confold', command)
                self.assertEqual({arg for arg in command if arg.startswith('php')},
                                 set(self.state['installed']) - {'php8.4-redis'})
                self.assertIn(['systemctl', 'restart', 'php8.4-fpm'], self.commands)
                self.assertIn(['systemctl', 'is-active', '--quiet', 'php8.4-fpm'], self.commands)

    def test_old_or_missing_candidates_do_not_install_or_restart(self):
        for version in ('8.4.9-1', '8.4.27-1', '8.4.28-1', '8.4.29~rc1-1', '(none)'):
            with self.subTest(version=version):
                self.state['candidate'] = version
                self.assertIn('does not provide PHP 8.4.29', self.run_upgrade(1))
                self.assertFalse(any('install' in cmd or cmd[0] == 'systemctl' for cmd in self.commands))

    def test_fpm_candidate_is_checked_independently(self):
        self.state['candidates'] = {'php8.4-fpm': '8.4.28-1'}
        self.assertIn('php8.4-fpm: candidate 8.4.28-1', self.run_upgrade(1))
        self.assertFalse(any('install' in cmd for cmd in self.commands))

    def test_missing_php_fails_before_apt(self):
        self.state['installed'] = {}
        self.assertIn('existing PHP 8.4 installation', self.run_upgrade(1))
        self.assertFalse(any(cmd[0] == 'apt-get' for cmd in self.commands))

    def test_unsupported_os_stops_before_repository_or_package_changes(self):
        self.prepare_fresh_install()
        for distro, release in (('debian', '11'), ('ubuntu', '24.04')):
            self.os_release.write_text(f'ID={distro}\nVERSION_ID={release}\n')
            for argument in (None, '--upgrade-only'):
                with self.subTest(distro=distro, release=release, argument=argument):
                    output = self.run_upgrade(1, argument)
                    self.assertIn('require Debian 12 or 13', output)
                    self.assertNotIn('Set up PHP repository', output)
                    self.assertEqual(self.commands, [])

    def test_unknown_options_do_not_run_commands(self):
        self.run_upgrade(1, '--unknown')
        self.assertEqual(self.commands, [])

    def test_unrelated_repository_refresh_failure_does_not_block_a_patched_php_candidate(self):
        self.state['refresh_error'] = 100
        output = self.run_upgrade()
        self.assertIn('Some package lists could not be refreshed', output)
        self.assertIn('PHP security update verified', output)
        self.assertIn(['systemctl', 'restart', 'php8.4-fpm'], self.commands)
        for command in self.commands:
            if command[0] == 'apt-get':
                self.assertNotIn('--allow-unauthenticated', command)
                self.assertFalse(any('AllowInsecure' in arg or 'AllowUnauthenticated' in arg
                                     for arg in command))

    def test_failed_refresh_with_an_old_or_missing_php_candidate_still_stops_patching(self):
        self.state['refresh_error'] = 100
        for version in ('8.4.28-1', '(none)'):
            with self.subTest(version=version):
                self.state['candidate'] = version
                output = self.run_upgrade(1)
                self.assertIn('does not provide PHP 8.4.29', output)
                self.assertNotIn('PHP security update verified', output)
                self.assertFalse(any('install' in cmd or cmd[0] == 'systemctl' for cmd in self.commands))

    def test_install_or_authentication_failure_is_not_reported_as_success(self):
        self.state['install_error'] = 100
        for refresh_error in (0, 100):
            with self.subTest(refresh_error=refresh_error):
                self.state['refresh_error'] = refresh_error
                self.assertNotIn('PHP security update verified', self.run_upgrade(100))
                self.assertFalse(any(cmd[0] == 'systemctl' for cmd in self.commands))

    def test_successful_apt_exit_with_unpatched_packages_is_rejected(self):
        self.state['no_upgrade'] = True
        self.assertIn('is still 8.4.28-1', self.run_upgrade(1))
        self.assertFalse(any(cmd[0] == 'systemctl' for cmd in self.commands))

    def test_old_runtime_binaries_are_rejected(self):
        for binary in ('cli_version', 'fpm_version'):
            with self.subTest(binary=binary):
                self.state[binary] = '8.4.28'
                self.assertIn('CLI/FPM binaries', self.run_upgrade(1))
                self.assertFalse(any(cmd[0] == 'systemctl' for cmd in self.commands))
                del self.state[binary]

    def test_config_restart_and_inactive_service_errors_are_not_success(self):
        for failure in ('config_error', 'restart_error', 'active_error'):
            with self.subTest(failure=failure):
                self.state[failure] = 1
                self.assertNotIn('PHP security update verified', self.run_upgrade(1))
                del self.state[failure]

    def test_only_an_active_sip_firewall_is_restarted_after_patching(self):
        restart = ['systemctl', 'try-restart', 'fspbx-sip-firewall.service']
        for status in (0, 3, 4):  # Active, inactive, unit missing.
            with self.subTest(status=status):
                self.state['sip_firewall_status'] = status
                self.run_upgrade()
                self.assertEqual(self.commands.count(restart), int(status == 0))
                if status == 0:
                    self.assertLess(self.commands.index(['systemctl', 'is-active', '--quiet', 'php8.4-fpm']),
                                    self.commands.index(restart))

    def test_sip_firewall_restart_failure_warns_and_preserves_a_successful_patch(self):
        self.state.update(sip_firewall_status=0, sip_firewall_restart_error=1)
        output = self.run_upgrade()
        self.assertIn('Could not restart the FS PBX SIP firewall', output)
        self.assertIn('PHP security update verified', output)

    def test_version_probe_checks_both_binaries_without_package_or_service_work(self):
        for cli, fpm, expected in (('8.4.29', '8.4.29', 0), ('8.4.30', '8.4.30', 0),
                                   ('8.4.28', '8.4.29', 1), ('8.4.29', '8.4.28', 1),
                                   ('8.4.28', '8.4.28', 1), ('8.4.29RC1', '8.4.29', 1),
                                   ('8.5.0', '8.4.29', 1), ('8.4.29', '8.5.0', 1)):
            with self.subTest(cli=cli, fpm=fpm):
                self.state.update(cli_version=cli, fpm_version=fpm)
                self.assertIn(f'PHP CLI {cli}, FPM {fpm}', self.run_upgrade(expected, '--check-version'))
                self.assertEqual([cmd[0] for cmd in self.commands], ['php-fpm8.4', 'php8.4'])

    def test_already_patched_and_newer_packages_are_safe_to_rerun(self):
        for version in ('8.4.29-1~deb13u1', '8.4.30-1~deb13u1'):
            with self.subTest(version=version):
                self.state['candidate'] = version
                for package in self.state['installed']:
                    if package != 'php8.4-redis':
                        self.state['installed'][package] = version
                self.assertIn('PHP security update verified', self.run_upgrade())


if __name__ == '__main__':
    unittest.main()
