<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Repository\CommandesRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use App\Repository\AvisRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use App\Form\EmployeType;
use Doctrine\ODM\MongoDB\DocumentManager;
use App\Document\StatistiquesCommandes;
use App\Repository\MenuRepository;
use App\Entity\Avis;






final class AdminController extends AbstractController
{
    #[Route('/admin', name: 'app_admin')]
    public function index(CommandesRepository $commandesRepository, Request $request, Avisrepository $avisRepository, UserRepository $userRepository, DocumentManager $documentManager, MenuRepository $menuRepository): Response
    {
        $statut = $request->query->get('statut');
        $client = $request->query->get('client');
        $employes = $userRepository->findAll();

        $menuId = $request->query->get('menu_id');
        $dateDebut = $request->query->get('date_debut');
        $dateFin = $request->query->get('date_fin');

        $builder = $documentManager->getRepository(StatistiquesCommandes::class)
            ->createAggregationBuilder();

        if ($menuId) {
            $builder->match()->field('menuId')->equals((int)$menuId);
        }

        if ($dateDebut && $dateFin) {
            $builder->match()
                ->field('date_commande')
                ->gte(new \DateTime($dateDebut))
                ->lte(new \DateTime($dateFin));
        }

        $statsParMenu = $builder
            ->group()
            ->field('id')->expression('$menuId')
            ->field('titre')->first('$titre')
            ->field('nombreCommandes')->sum(1)
            ->field('chiffreAffaires')->sum('$prix_total')
            ->execute()
            ->toArray();

        if ($statut) {
            $commandes = $commandesRepository->findBy(['statut' => $statut]);
        } elseif ($client) {
            $commandes = $commandesRepository->findByClient($client);
        } else {
            $commandes = $commandesRepository->findAll();
        }

        $avis = $avisRepository->findBy(['statut' => Avis::STATUT_EN_ATTENTE]);


        return $this->render('admin/index.html.twig', [
            'statut' => $statut,
            'client' => $client,
            'commandes' => $commandes,
            'avis' => $avis,
            'employes' => $employes,
            'statsParMenu' => $statsParMenu,
            'menus' => $menuRepository->findAll(),
        ]);
    }

    #[Route('/admin/employe/creer', name: 'app_creer_employe')]
    public function register(Request $request, UserPasswordHasherInterface $userPasswordHasher, Security $security, EntityManagerInterface $entityManager, MailerInterface $mailer): Response
    {
        $user = new User();
        $user->setNom('');
        $user->setPrenom('');
        $user->setTelephone('');
        $user->setAdresse('');
        $user->setVille('');
        $user->setPays('');
        $user->setIsActive(true);
        $user->setRoles(['ROLE_EMPLOYE']);
        $form = $this->createForm(EmployeType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var string $password */
            $password = $form->get('password')->getData();

            // encode the plain password
            $user->setPassword($userPasswordHasher->hashPassword($user, $password));

            $entityManager->persist($user);
            $entityManager->flush();

            $email = (new TemplatedEmail())
                ->from('contact@vite-et-gourmand.fr')
                ->to($user->getEmail())
                ->subject('bienvenu')
                ->htmlTemplate('emails/bienvenu.html.twig')
                ->context(['user' => $user]);
            $mailer->send($email);


            return $this->redirectToRoute('app_admin');
        }

        return $this->render('admin/creer_employe.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/admin/employe/{id}/desactiver', name: 'app_desactiver_employe')]
    public function desactiver(int $id, EntityManagerInterface $entityManager, UserRepository $userRepository, Request $request): Response
    {
        $user = $userRepository->find($id);
        if (!$this->isCsrfTokenValid('desactiver' . $id, $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        if (!$user) {
            throw $this->createNotFoundException();
        }

        if (!in_array('ROLE_EMPLOYE', $user->getRoles())) {
            throw $this->createAccessDeniedException();
        }
        $user->setIsActive(false);
        $user->setRoles([]);

        $entityManager->persist($user);
        $entityManager->flush();

        return $this->redirectToRoute('app_admin');
    }
}
