# GitHub Actions deployment

The workflow at `.github/workflows/deploy-php.yml` deploys changes from `main` when files under `php-app/` change. It also supports manual runs. It copies app files to `/opt/php-app`, excludes `.env`, builds the Docker image on the VPS, and waits for the container health check.

The workflow skips deployments until the repository variable `VPS_DEPLOY_ENABLED` equals `true`.

## VPS deploy account

Create a dedicated account on the VPS. Run as root:

```bash
adduser --disabled-password --gecos "" jfrdeploy
usermod -aG docker jfrdeploy
chown -R jfrdeploy:jfrdeploy /opt/php-app
chmod 600 /opt/php-app/.env
install -d -o jfrdeploy -g jfrdeploy -m 700 /home/jfrdeploy/.ssh
nano /home/jfrdeploy/.ssh/authorized_keys
```

Paste the deployment public key into `authorized_keys` with the `restrict` option before the key type, save, then run:

```bash
chown jfrdeploy:jfrdeploy /home/jfrdeploy/.ssh/authorized_keys
chmod 600 /home/jfrdeploy/.ssh/authorized_keys
```

The `docker` group grants root-equivalent access. Use this account only for the repository's deployment workflow. Never use the VPS root password in GitHub Actions.

## GitHub configuration

Repository variables:

| Name | Value |
| --- | --- |
| `VPS_DEPLOY_ENABLED` | `false` until SSH setup is verified; then `true` |
| `VPS_HOST` | `200.141.7.30` |
| `VPS_USER` | `jfrdeploy` |

Repository secrets:

| Name | Value |
| --- | --- |
| `VPS_SSH_KEY` | Private half of the deployment key |
| `VPS_KNOWN_HOSTS` | Verified SSH host-key line for `200.141.7.30` |

Verify the VPS SSH host-key fingerprint in its console with:

```bash
ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub
```

Compare it with the fingerprint from the local `ssh-keyscan` result before saving the matching host-key line as `VPS_KNOWN_HOSTS`. Do not use unverified `ssh-keyscan` output.

Keep the database `.env` only on the VPS. The workflow excludes `.env` during file sync. Do not enable deployment until the deploy account can connect, write `/opt/php-app`, run Docker Compose, and the host key is verified.

After setup, pushes to `main` that modify `php-app/` trigger deployment. DNS is not changed by the workflow; the live domain cutover remains a separate operation.
